<?php

declare(strict_types=1);

namespace Tipi\Translations\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use JsonException;
use Tipi\ContentDimensions\Concerns\HasJsonDimensions;
use Tipi\ContentDimensions\Concerns\HasSharedTableDimensions;
use Tipi\ContentDimensions\Concerns\HasTableDimensions;
use Tipi\ContentDimensions\Config\SharedTableConfig;
use Tipi\Translations\Attributes\Translatable;
use Tipi\Translations\Contracts\TranslatableModel;
use Tipi\Translations\Support\TranslatableAttributes;

/**
 * Converts translations stored by 0.4 to the formats of 0.5
 * (content-dimensions'), in place:
 *
 * - JSON storage: the keys of each translatable column, {"en": …} to
 *   {"locale:en": …};
 * - table storage: the coordinate column (renamed from locale_code by the
 *   application's schema first), "en" to "locale:en";
 * - shared storage: the rows of 0.4's table ("translations") are copied
 *   into content-dimensions' shared table, which must exist. The old
 *   table is left for the application to drop.
 *
 * Values already converted are left alone, so running it again changes
 * nothing. Rows are written with the query builder: no model events, no
 * timestamps.
 *
 * The command (translations:upgrade) is the public API, not the class.
 *
 * @internal
 */
final class UpgradeTranslationsCommand extends Command
{
    protected $signature = 'translations:upgrade
        {--model=* : The translatable models with JSON or table storage}
        {--shared-table=translations : The shared table of 0.4, copied when it exists}
        {--dry-run : Report what would change without changing anything}
        {--chunk=500 : Rows per query}';

    protected $description = 'Convert translations stored by Translations 0.4 to the formats of 0.5';

    private const string PREFIX = Translatable::DIMENSION.':';

    public function handle(SharedTableConfig $shared): int
    {
        $classes = $this->option('model');
        $classes = is_array($classes) ? $classes : [];
        $chunk = max(1, (int) $this->option('chunk'));
        $dryRun = (bool) $this->option('dry-run');

        foreach ($classes as $class) {
            if (! is_string($class) || ! is_subclass_of($class, Model::class) || ! is_subclass_of($class, TranslatableModel::class)) {
                $this->components->error('['.(is_string($class) ? $class : get_debug_type($class)).'] is not a translatable model.');

                return self::FAILURE;
            }
        }

        $failed = false;

        foreach ($classes as $class) {
            /** @var Model&TranslatableModel $model */
            $model = new $class;
            $traits = class_uses_recursive($class);

            $result = match (true) {
                isset($traits[HasJsonDimensions::class]) => $this->upgradeJson($model, $chunk, $dryRun),
                isset($traits[HasTableDimensions::class]) => $this->upgradeTable($model, $dryRun),
                isset($traits[HasSharedTableDimensions::class]) => $this->skipShared($model),
                default => $this->unknownStorage($model),
            };

            $failed = $failed || ! $result;
        }

        $failed = ! $this->upgradeShared(new ($shared->model), (string) $this->option('shared-table'), $chunk, $dryRun) || $failed;

        if ($classes === []) {
            $this->components->info('Name models with JSON or table storage with --model to convert them.');
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /**
     * Prefix the keys of each translatable JSON column.
     */
    private function upgradeJson(Model&TranslatableModel $model, int $chunk, bool $dryRun): bool
    {
        $attributes = $this->localeOnlyAttributes($model);
        $key = $model->getKeyName();
        $changed = 0;
        $conflicts = [];

        $model->newQueryWithoutScopes()->toBase()
            ->select([$key, ...$attributes])
            ->chunkById($chunk, function ($rows) use ($model, $attributes, $key, $dryRun, &$changed, &$conflicts): void {
                foreach ($rows as $row) {
                    $updates = [];

                    foreach ($attributes as $attribute) {
                        $converted = $this->convertJson($row->{$attribute});

                        if ($converted === false) {
                            $conflicts[] = "[{$row->{$key}}] {$attribute}";
                        } elseif ($converted !== null) {
                            $updates[$attribute] = $converted;
                        }
                    }

                    if ($updates !== []) {
                        $changed++;

                        if (! $dryRun) {
                            $model->newQueryWithoutScopes()->toBase()->where($key, $row->{$key})->update($updates);
                        }
                    }
                }
            }, $key);

        foreach (array_slice($conflicts, 0, 20) as $conflict) {
            $this->components->warn($model::class.": {$conflict} could not be converted (not a JSON object, or it has both \"en\" and \"locale:en\"). Fix it, then run the command again.");
        }

        $this->components->info(sprintf('%s: %d rows %s.', $model::class, $changed, $dryRun ? 'would be converted' : 'converted'));

        return $conflicts === [];
    }

    /**
     * The column's JSON with bare locale keys prefixed: null when there is
     * nothing to change, false when it can't be converted.
     */
    private function convertJson(mixed $raw): string|false|null
    {
        if ($raw === null || $raw === '') {
            return null;
        }

        try {
            $values = json_decode((string) $raw, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return false;
        }

        if ($values === null || $values === []) {
            return null;
        }

        if (! is_array($values) || array_is_list($values)) {
            return false;
        }

        $converted = [];
        $changed = false;

        foreach ($values as $locale => $value) {
            $target = str_contains((string) $locale, ':') ? (string) $locale : self::PREFIX.$locale;
            $changed = $changed || $target !== (string) $locale;

            if (array_key_exists($target, $converted)) {
                return false;
            }

            $converted[$target] = $value;
        }

        if (! $changed) {
            return null;
        }

        // Ordered like content-dimensions writes it.
        ksort($converted, SORT_STRING);

        return json_encode($converted, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    /**
     * Prefix the coordinate column of the model's translation table.
     */
    private function upgradeTable(Model&TranslatableModel $model, bool $dryRun): bool
    {
        if (! method_exists($model, 'dimensionalValues')) {
            return $this->unknownStorage($model);
        }

        $related = $model->dimensionalValues()->getRelated();
        $table = $related->getTable();
        $schema = $related->getConnection()->getSchemaBuilder();

        if (! $schema->hasColumn($table, 'coordinate')) {
            $this->components->error(sprintf(
                '%s: [%s] has no "coordinate" column. Rename its "locale_code" column to "coordinate" (with a length of 255) in your schema and migrate first.',
                $model::class,
                $table,
            ));

            return false;
        }

        $rows = $related->newQuery()->toBase()->where('coordinate', 'not like', '%:%');
        $count = $dryRun
            ? $rows->count()
            : $rows->update(['coordinate' => $related->getConnection()->raw($this->prefixSql($related->getConnection(), 'coordinate'))]);

        $this->components->info(sprintf('%s: %d rows of [%s] %s.', $model::class, $count, $table, $dryRun ? 'would be converted' : 'converted'));

        return true;
    }

    private function skipShared(Model $model): bool
    {
        $this->components->info($model::class.': shared storage, converted with the shared table below.');

        return true;
    }

    private function unknownStorage(Model $model): bool
    {
        $this->components->error($model::class.': no Translations storage trait (HasJsonTranslations, HasTableTranslations or HasSharedTableTranslations).');

        return false;
    }

    /**
     * Copy the rows of 0.4's shared table into content-dimensions' shared
     * table, skipping those already there.
     */
    private function upgradeShared(Model $target, string $from, int $chunk, bool $dryRun): bool
    {
        $connection = $target->getConnection();
        $schema = $connection->getSchemaBuilder();

        if ($from === '' || ! $schema->hasTable($from)) {
            return true;
        }

        if (! $schema->hasColumn($from, 'translatable_type')) {
            $this->components->error("[{$from}] is not the shared table of Translations 0.4: name it with --shared-table.");

            return false;
        }

        $table = $target->getTable();

        if (! $schema->hasTable($table)) {
            $this->components->error("[{$table}] does not exist. Enable content-dimensions' shared table ([tipi.content-dimensions.shared.register_schema]), generate and migrate first.");

            return false;
        }

        $grammar = $connection->getQueryGrammar();
        $copied = 0;

        $pending = fn (): Builder => $connection->table($from)
            ->whereNotExists(fn (Builder $query): Builder => $query
                ->selectRaw('1')
                ->from($table)
                ->whereColumn("{$table}.owner_type", "{$from}.translatable_type")
                ->whereColumn("{$table}.owner_id", "{$from}.translatable_id")
                ->whereColumn("{$table}.attribute", "{$from}.attribute")
                ->whereRaw($grammar->wrap("{$table}.coordinate").' = '.$this->prefixSql($connection, "{$from}.locale_code")));

        if ($dryRun) {
            $copied = $pending()->count();
        } else {
            $pending()->chunkById($chunk, function ($rows) use ($connection, $table, &$copied): void {
                $copied += $connection->table($table)->insertOrIgnore($rows->map(static fn (object $row): array => [
                    'owner_type' => $row->translatable_type,
                    'owner_id' => $row->translatable_id,
                    'attribute' => $row->attribute,
                    'coordinate' => self::PREFIX.$row->locale_code,
                    'value' => $row->value,
                    'created_at' => $row->created_at ?? null,
                    'updated_at' => $row->updated_at ?? null,
                ])->all());
            }, "{$from}.id", 'id');
        }

        $this->components->info(sprintf(
            '[%s] %d rows %s [%s].%s',
            $from,
            $copied,
            $dryRun ? 'would be copied to' : 'copied to',
            $table,
            $dryRun ? '' : " Drop [{$from}] once you have checked the translations.",
        ));

        return true;
    }

    /**
     * The translatable attributes stored by the locale alone: what 0.4
     * stored.
     *
     * @return list<string>
     */
    private function localeOnlyAttributes(Model&TranslatableModel $model): array
    {
        $attributes = [];

        foreach ($model->getTranslatableAttributes() as $attribute) {
            if (TranslatableAttributes::variesByLocaleAlone($model::class, $attribute)) {
                $attributes[] = $attribute;
            } else {
                $this->components->warn($model::class.": [{$attribute}] varies by other dimensions too, so 0.4 did not store it: left as is.");
            }
        }

        return $attributes;
    }

    /**
     * SQL prefixing a column with "locale:".
     */
    private function prefixSql(Connection $connection, string $column): string
    {
        $wrapped = $connection->getQueryGrammar()->wrap($column);
        $prefix = $connection->getPdo()->quote(self::PREFIX);

        return in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)
            ? "concat({$prefix}, {$wrapped})"
            : "{$prefix} || {$wrapped}";
    }
}

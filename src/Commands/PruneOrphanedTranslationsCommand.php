<?php

declare(strict_types=1);

namespace Tipi\Translations\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\Builder;
use Tipi\Translations\Config\TranslationsConfig;
use Tipi\Translations\Support\MorphKeyType;

/**
 * Deletes translation states whose model no longer exists. Models delete
 * their states themselves; states are left behind only when models are
 * deleted without Eloquent (query builder deletes, raw SQL, cascades from
 * other tables). Run it after such deletes, or on a schedule, with
 * content-dimensions:prune-orphans for shared storage's values.
 *
 * The command (translations:prune-orphans) is the public API, not the class.
 *
 * @internal
 */
final class PruneOrphanedTranslationsCommand extends Command
{
    protected $signature = 'translations:prune-orphans
        {--pretend : Count the orphaned rows without deleting them}';

    protected $description = 'Delete translation states whose model no longer exists';

    public function handle(TranslationsConfig $config): int
    {
        $keyType = $config->polymorphic->resolvedKeyType();

        /** @var Model $rows */
        $rows = new ($config->states->model);

        if (! $rows->getConnection()->getSchemaBuilder()->hasTable($rows->getTable())) {
            return self::SUCCESS;
        }

        foreach ($rows->newQuery()->toBase()->distinct()->orderBy('translatable_type')->pluck('translatable_type') as $type) {
            $this->prune($rows, (string) $type, $keyType);
        }

        return self::SUCCESS;
    }

    private function prune(Model $rows, string $type, MorphKeyType $keyType): void
    {
        $owner = Relation::getMorphedModel($type) ?? $type;
        $table = $rows->getTable();

        if (! class_exists($owner) || ! is_a($owner, Model::class, true)) {
            $this->components->warn("[{$table}] Skipped [{$type}]: no model class. Delete its rows yourself if the model was removed.");

            return;
        }

        /** @var Model $model */
        $model = new $owner;

        if ($model->getConnection()->getName() !== $rows->getConnection()->getName()) {
            $this->components->warn("[{$table}] Skipped [{$type}]: the model is on another connection.");

            return;
        }

        $connection = $rows->getConnection();
        $grammar = $connection->getQueryGrammar();
        $ownerKey = $keyType->ownerKeySql($connection, $grammar->wrap($model->getQualifiedKeyName()));

        $orphans = $rows->newQuery()->toBase()
            ->where('translatable_type', $type)
            ->whereNotExists(fn (Builder $query): Builder => $query
                ->selectRaw('1')
                ->from($model->getTable())
                ->whereRaw($grammar->wrap($rows->qualifyColumn('translatable_id'))." = {$ownerKey}"));

        $count = $this->option('pretend') ? $orphans->count() : $orphans->delete();

        $this->components->info(sprintf('[%s] %s %d orphaned rows of [%s].', $table, $this->option('pretend') ? 'Found' : 'Deleted', $count, $type));
    }
}

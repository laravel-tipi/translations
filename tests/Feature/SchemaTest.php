<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tipi\DbSchema\SchemaRegistry;
use Tipi\Translations\Schemas\IntegerKeyTranslationSchema;
use Tipi\Translations\Schemas\IntegerKeyTranslationStateSchema;
use Tipi\Translations\Schemas\StringKeyTranslationSchema;
use Tipi\Translations\Schemas\StringKeyTranslationStateSchema;
use Tipi\Translations\Schemas\UlidKeyTranslationStateSchema;
use Tipi\Translations\Schemas\UuidKeyTranslationSchema;
use Tipi\Translations\Schemas\UuidKeyTranslationStateSchema;
use Tipi\Translations\Tests\Fixtures\AppSchemas\AppTranslationSchema;
use Tipi\Translations\Tests\Fixtures\Models\SecondaryTranslation;
use Tipi\Translations\Tests\Fixtures\Models\SecondaryTranslationState;
use Tipi\Translations\Tests\Fixtures\Models\SharedArticle;
use Tipi\Translations\Tests\Fixtures\Models\StatefulSharedArticle;
use Tipi\Translations\Tests\TestCase;

/*
 | The package tables are declared with laravel-tipi/db-schema: generated
 | by schema:generate, created by migrate, rolled back, checked for drift,
 | and enforced by the database on every engine.
 */

/**
 * The registered schema classes, as a schema:* command sees them, for
 * options below tipi.translations. Nothing is discovered.
 *
 * @param  array<string, mixed>  $translations
 * @return list<string>
 */
function registeredSchemas(array $translations = []): array
{
    config()->set('tipi.translations', require __DIR__.'/../../config/tipi/translations.php');
    test()->useSchemaDirectory(TestCase::temporaryDirectory());
    test()->configureTranslations($translations);

    return resolve(SchemaRegistry::class)->classes();
}

/**
 * Run a schema:* command, returning its exit code and output.
 *
 * @param  array<string, mixed>  $parameters
 * @return array{0: int, 1: string}
 */
function schemaCommand(string $command, array $parameters = []): array
{
    $status = Artisan::call($command, ['--no-interaction' => true, ...$parameters]);

    return [$status, Artisan::output()];
}

/**
 * Point DB Schema at a new directory, managing only the package tables,
 * and drop the tables the suite created, so they can be generated anew.
 */
function managePackageTablesOnly(): string
{
    Schema::dropIfExists('translations');
    Schema::dropIfExists('translation_states');

    $directory = TestCase::temporaryDirectory();
    test()->useSchemaDirectory($directory);
    test()->configureTranslations(['shared.register_schema' => true, 'states.register_schema' => true]);

    return $directory;
}

describe('registration', function (): void {
    it('registers no table by default: JSON and table storage need none', function (): void {
        expect(registeredSchemas())->toBe([]);
    });

    it('registers the enabled package schemas for the resolved key type', function (): void {
        $both = ['shared.register_schema' => true, 'states.register_schema' => true];

        expect(registeredSchemas($both))->toBe([IntegerKeyTranslationSchema::class, IntegerKeyTranslationStateSchema::class])
            ->and(registeredSchemas([...$both, 'polymorphic.key_type' => 'string']))->toBe([StringKeyTranslationSchema::class, StringKeyTranslationStateSchema::class])
            ->and(registeredSchemas(['states.register_schema' => true, 'polymorphic.key_type' => 'uuid']))->toBe([UuidKeyTranslationStateSchema::class])
            ->and(registeredSchemas(['shared.register_schema' => true, 'polymorphic.key_type' => 'uuid']))->toBe([UuidKeyTranslationSchema::class]);

        Schema::morphUsingUlids();

        try {
            expect(registeredSchemas(['states.register_schema' => true]))->toBe([UlidKeyTranslationStateSchema::class]);
        } finally {
            Schema::defaultMorphKeyType('int');
        }
    });
});

describe('generated tables', function (): void {
    it('creates the declared columns and keys', function (): void {
        $columns = collect(Schema::getColumns('translations'))->keyBy('name');
        $indexes = collect(Schema::getIndexes('translations'))->keyBy('name');

        expect($columns->keys()->sort()->values()->all())->toBe(['attribute', 'created_at', 'id', 'locale_code', 'translatable_id', 'translatable_type', 'updated_at', 'value'])
            ->and($columns->filter(fn (array $column): bool => $column['nullable'])->keys()->sort()->values()->all())->toBe(['created_at', 'updated_at'])
            ->and($indexes['tipi_translations_owner_unique'])->toMatchArray(['columns' => ['translatable_type', 'translatable_id', 'locale_code', 'attribute'], 'unique' => true])
            ->and($columns['translatable_id']['type_name'])->toBe(match (TestCase::databaseDriver()) {
                'mysql' => 'bigint',
                'pgsql' => 'int8',
                'sqlite' => 'integer',
            });

        $columns = collect(Schema::getColumns('translation_states'))->keyBy('name');

        expect($columns->keys()->sort()->values()->all())->toBe(['created_at', 'drafts', 'id', 'locale_code', 'outdated_at', 'sources', 'status', 'translatable_id', 'translatable_type', 'updated_at'])
            ->and($columns->reject(fn (array $column): bool => $column['nullable'])->keys()->sort()->values()->all())->toBe(['id', 'locale_code', 'translatable_id', 'translatable_type'])
            ->and(collect(Schema::getIndexes('translation_states'))->firstWhere('name', 'tipi_translation_states_owner_unique'))
            ->toMatchArray(['columns' => ['translatable_type', 'translatable_id', 'locale_code'], 'unique' => true]);
    });

    it('creates the key column of each key type', function (string $keyType, array $types): void {
        $this->recreatePackageTables(['polymorphic.key_type' => $keyType]);

        foreach (['translations', 'translation_states'] as $table) {
            expect(collect(Schema::getColumns($table))->firstWhere('name', 'translatable_id')['type_name'])->toBe($types[TestCase::databaseDriver()]);
        }
    })->with([
        'uuid' => ['uuid', ['mysql' => 'char', 'pgsql' => 'uuid', 'sqlite' => 'varchar']],
        'ulid' => ['ulid', ['mysql' => 'char', 'pgsql' => 'bpchar', 'sqlite' => 'varchar']],
        'string' => ['string', ['mysql' => 'varchar', 'pgsql' => 'varchar', 'sqlite' => 'varchar']],
    ]);

    it('enforces one row per model, locale and attribute', function (): void {
        $row = ['translatable_type' => SharedArticle::class, 'translatable_id' => 1, 'locale_code' => 'en', 'attribute' => 'title', 'value' => '"Saperavi"'];

        DB::table('translations')->insert($row);
        DB::table('translations')->insert([...$row, 'attribute' => 'body']);

        expect(fn () => DB::table('translations')->insert($row))->toThrow(UniqueConstraintViolationException::class);
    });

    it('enforces one state per model and locale', function (): void {
        $row = ['translatable_type' => SharedArticle::class, 'translatable_id' => 1, 'locale_code' => 'en'];

        DB::table('translation_states')->insert($row);
        DB::table('translation_states')->insert([...$row, 'locale_code' => 'ka']);

        expect(fn () => DB::table('translation_states')->insert($row))->toThrow(UniqueConstraintViolationException::class);
    });

    it('never stores a translation without value or owner', function (array $missing): void {
        $row = ['translatable_type' => SharedArticle::class, 'translatable_id' => 1, 'locale_code' => 'en', 'attribute' => 'title', 'value' => '"Saperavi"'];

        expect(fn () => DB::table('translations')->insert([...$row, ...$missing]))->toThrow(QueryException::class);
    })->with([
        'value' => [['value' => null]],
        'owner type' => [['translatable_type' => null]],
        'owner key' => [['translatable_id' => null]],
        'locale' => [['locale_code' => null]],
        'attribute' => [['attribute' => null]],
    ]);
});

describe('lifecycle', function (): void {
    it('generates, migrates, reports, detects drift and rolls back', function (): void {
        $directory = managePackageTablesOnly();

        [$status, $output] = schemaCommand('schema:generate');
        expect($status)->toBe(0, $output)
            ->and(File::glob("{$directory}/migrations/*.php"))->toHaveCount(1);

        // Generated, not run yet: pending, which is not drift.
        [$status, $output] = schemaCommand('schema:status');
        expect($status)->toBe(0)
            ->and($output)->toContain('1 pending')
            ->and($output)->toContain('absent as expected');

        $this->migrate("{$directory}/migrations");

        [$status, $output] = schemaCommand('schema:status');
        expect($status)->toBe(0, $output)
            ->and(schemaCommand('schema:diff', ['--check' => true])[0])->toBe(0)
            ->and(schemaCommand('schema:validate')[0])->toBe(0)
            ->and(Schema::hasTable('translations'))->toBeTrue()
            ->and(Schema::hasTable('translation_states'))->toBeTrue();

        // A change made outside the generated migrations is drift.
        Schema::table('translations', fn ($table) => $table->dropUnique('tipi_translations_owner_unique'));

        [$status, $output] = schemaCommand('schema:status');
        expect($status)->toBe(1, $output)
            ->and($output)->toContain('translations');

        Schema::table('translations', fn ($table) => $table->unique(['translatable_type', 'translatable_id', 'locale_code', 'attribute'], 'tipi_translations_owner_unique'));

        expect(schemaCommand('schema:status')[0])->toBe(0);

        $this->artisan('migrate:rollback', ['--path' => "{$directory}/migrations", '--realpath' => true, '--force' => true])->assertSuccessful();

        expect(Schema::hasTable('translations'))->toBeFalse()
            ->and(Schema::hasTable('translation_states'))->toBeFalse();

        $this->migrate("{$directory}/migrations");

        expect(schemaCommand('schema:status')[0])->toBe(0);

        // Upgrading changes nothing by itself: the same declarations generate nothing.
        expect(schemaCommand('schema:generate', ['--dry-run' => true]))->sequence(
            fn ($status) => $status->toBe(0),
            fn ($output) => $output->not->toContain('create table'),
        );
    });

    it('declares the tables of custom models on their connection', function (): void {
        $config = ['shared.model' => SecondaryTranslation::class, 'states.model' => SecondaryTranslationState::class];

        $this->migrate($this->generateMigrations($config, connection: 'secondary'), 'secondary');
        $this->configureTranslations($config);

        expect(Schema::connection('secondary')->hasTable('wine_translations'))->toBeTrue()
            ->and(Schema::connection('secondary')->hasTable('wine_translation_states'))->toBeTrue()
            ->and(collect(Schema::connection('secondary')->getIndexes('wine_translations'))->pluck('name'))->toContain('tipi_translations_owner_unique');

        $article = (new StatefulSharedArticle)->setConnection('secondary')->setTranslation('title', 'en', 'Saperavi');
        $article->save();
        $article->markTranslationOutdated('en');

        expect(DB::connection('secondary')->table('wine_translations')->count())->toBe(1)
            ->and(DB::connection('secondary')->table('wine_translation_states')->count())->toBe(1)
            ->and(StatefulSharedArticle::on('secondary')->findOrFail($article->getKey())->getTranslation('title', 'en'))->toBe('Saperavi')
            ->and(DB::table('translations')->count())->toBe(0);
    });

    it('lets the application own a table with its own schema', function (): void {
        $directory = managePackageTablesOnly();

        resolve(SchemaRegistry::class)->register(AppTranslationSchema::class);

        // Two schemas for one table are refused, naming both.
        [$status, $output] = schemaCommand('schema:validate');
        expect($status)->toBe(1)
            ->and($output)->toContain(AppTranslationSchema::class)
            ->and($output)->toContain(IntegerKeyTranslationSchema::class);

        $this->configureTranslations(['shared.register_schema' => false]);
        resolve(SchemaRegistry::class)->register(AppTranslationSchema::class);

        [$status, $output] = schemaCommand('schema:generate');
        expect($status)->toBe(0, $output);

        $this->migrate("{$directory}/migrations");

        $article = article(SharedArticle::class, ['en' => ['title' => 'Saperavi']]);

        expect(Schema::hasColumn('translations', 'reviewer'))->toBeTrue()
            ->and(reload($article)->getTranslation('title', 'en'))->toBe('Saperavi');
    });

    it('adopts and upgrades the tables of the 0.3 migrations, keeping their rows', function (): void {
        $directory = managePackageTablesOnly();
        (require __DIR__.'/../Fixtures/Legacy/translations_0_3_tables.php')();

        $article = article(StatefulSharedArticle::class, ['en' => ['title' => 'Saperavi'], 'ka' => ['title' => 'საფერავი']]);

        // PostgreSQL: Laravel's id() is a BIGSERIAL, the schemas declare an
        // identity, and DB Schema does not convert SERIAL columns. The
        // upgrade guide's statements convert them first, keeping the ids.
        if (TestCase::databaseDriver() === 'pgsql') {
            foreach (['translations', 'translation_states'] as $table) {
                DB::unprepared(<<<SQL
                    ALTER TABLE "{$table}" ALTER COLUMN "id" DROP DEFAULT;
                    DROP SEQUENCE "{$table}_id_seq";
                    ALTER TABLE "{$table}" ALTER COLUMN "id" ADD GENERATED BY DEFAULT AS IDENTITY;
                    SELECT setval(pg_get_serial_sequence('"{$table}"', 'id'), coalesce(max("id"), 0) + 1, false) FROM "{$table}";
                    SQL);
            }
        }

        [$status, $output] = schemaCommand('schema:snapshot', ['tables' => ['translations', 'translation_states'], '--from' => 'database', '--force' => true]);
        expect($status)->toBe(0, $output);

        [$status, $output] = schemaCommand('schema:generate');
        expect($status)->toBe(0, $output)
            ->and(File::glob("{$directory}/migrations/*.php"))->toHaveCount(1);

        $this->migrate("{$directory}/migrations");

        [$status, $output] = schemaCommand('schema:status');
        expect($status)->toBe(0, $output)
            ->and(collect(Schema::getIndexes('translations'))->pluck('name'))->toContain('tipi_translations_owner_unique')->not->toContain('translations_owner_unique')
            ->and(collect(Schema::getIndexes('translation_states'))->pluck('name'))->toContain('tipi_translation_states_owner_unique')
            ->and(reload($article)->getAllTranslations())->toBe(['en' => ['title' => 'Saperavi'], 'ka' => ['title' => 'საფერავი']])
            ->and(reload($article)->getTranslationState('ka'))->not->toBeNull();

        // New rows get new ids after the adopted ones.
        $other = article(StatefulSharedArticle::class, ['en' => ['title' => 'Mtsvane']]);

        expect(DB::table('translations')->max('id'))->toBe(3)
            ->and(reload($other)->getTranslation('title', 'en'))->toBe('Mtsvane');
    });
});

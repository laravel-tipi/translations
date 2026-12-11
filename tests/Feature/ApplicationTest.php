<?php

declare(strict_types=1);

use Tipi\Translations\Models\TranslationState;
use Tipi\Translations\Tests\Fixtures\Enums\TranslationStatus;
use Tipi\Translations\Tests\Support\TemporaryApplication;

/*
 | A real Laravel application, run in separate processes: its own
 | config/tipi/translations.php overriding single options of nested groups
 | (and config/tipi/content-dimensions.php, for shared storage),
 | "php artisan config:cache", "schema:generate", "migrate" and
 | "schema:status", and HTTP requests that must not load anything of
 | DB Schema.
 */

/** A partial configuration: every group leaves options to the package defaults. */
const PARTIAL_TRANSLATIONS = [
    'states' => ['status_enum' => TranslationStatus::class],
    'polymorphic' => ['key_type' => 'int'],
];

/** Shared storage is content-dimensions'. */
const SHARED_STORAGE = ['shared' => ['register_schema' => true]];

const MERGED_TRANSLATIONS = [
    'states.register_schema' => false,
    'states.model' => TranslationState::class,
    'states.status_enum' => TranslationStatus::class,
    'polymorphic.key_type' => 'int',
];

/**
 * An application with its tables generated and migrated, and one article
 * per storage (key 1) translated into English.
 */
function installedApplication(array $translations = PARTIAL_TRANSLATIONS): TemporaryApplication
{
    $app = TemporaryApplication::create($translations, SHARED_STORAGE);

    foreach ([['schema:generate'], ['migrate', '--force']] as $command) {
        [$status, $output] = $app->artisan(...$command);
        expect($status)->toBe(0, $output);
    }

    $database = new PDO("sqlite:{$app->path}/database/database.sqlite");
    $database->exec(<<<'SQL'
        INSERT INTO json_articles (id, title) VALUES (1, '{"locale:en": "Saperavi"}');
        INSERT INTO shared_articles (id) VALUES (1);
        INSERT INTO dimensional_values (owner_type, owner_id, coordinate, attribute, value)
            VALUES ('Tipi\Translations\Tests\Fixtures\Models\SharedArticle', 1, 'locale:en', 'title', '"Mtsvane"');
        SQL);

    return $app;
}

it('merges partial nested overrides with the package defaults, also from the cached configuration', function (): void {
    $app = installedApplication();

    $uncached = $app->probe('/json/1');

    [$status, $output] = $app->artisan('config:cache');
    expect($status)->toBe(0, $output)
        ->and("{$app->path}/bootstrap/cache/config.php")->toBeFile();

    $cached = $app->probe('/json/1');

    expect($uncached['cached'])->toBeFalse()
        ->and($cached['cached'])->toBeTrue()
        ->and($uncached['config'])->toBe(MERGED_TRANSLATIONS)
        ->and($cached['config'])->toBe(MERGED_TRANSLATIONS)
        ->and($cached['body'])->toBe('Saperavi');

    // The cached file is what the application reads: editing the source no longer matters.
    $app->put('config/tipi/translations.php', '<?php return ["polymorphic" => ["key_type" => "bigint"]];');

    expect($app->probe('/json/1')['config'])->toBe(MERGED_TRANSLATIONS);

    [$status] = $app->artisan('config:clear');
    $broken = $app->probe('/json/1');

    expect($status)->toBe(0)
        ->and($broken['status'])->toBe(200)
        ->and($broken['error'])->toBe('Invalid configuration [tipi.translations.polymorphic.key_type]: expected null or one of "int", "uuid", "ulid", "string", string given.');
});

it('serves requests without DB Schema, and without the package configuration', function (): void {
    $app = installedApplication();

    foreach (['uncached', 'cached'] as $state) {
        $json = $app->probe('/json/1');
        $shared = $app->probe('/shared/1');

        // Shared storage is configured in content-dimensions.
        expect($json['body'])->toBe('Saperavi', $state)
            ->and($json['config_resolved_by_request'])->toBeFalse()
            ->and($shared['body'])->toBe('Mtsvane')
            ->and($shared['config_resolved_by_request'])->toBeFalse()
            ->and($shared['content_dimensions_config_resolved_by_request'])->toBeTrue();

        foreach ([$json, $shared] as $response) {
            expect($response['status'])->toBe(200)
                ->and($response['registry_resolved'])->toBeFalse()
                ->and($response['schema_classes'])->toBe([]);
        }

        $app->artisan('config:cache');
    }
});

it('creates the package tables with schema:generate and migrate, and reports them synchronized', function (): void {
    $app = installedApplication(['states' => ['register_schema' => false]]);
    $tables = "SELECT name FROM sqlite_master WHERE type = 'table' AND name IN ('dimensional_values', 'translation_states', 'translations') ORDER BY name";

    [$status, $output] = $app->artisan('schema:status');
    expect($status)->toBe(0, $output)
        ->and($output)->toContain('dimensional_values')
        ->and($output)->not->toContain('translation_states');

    $database = new PDO("sqlite:{$app->path}/database/database.sqlite");

    expect(glob("{$app->path}/database/migrations/*.php"))->toHaveCount(1)
        ->and(glob("{$app->path}/database/schemas/sqlite/*.json"))->not->toBeEmpty()
        ->and($database->query($tables)->fetchAll(PDO::FETCH_COLUMN))
        ->toBe(['dimensional_values']);

    // A configuration change that adds a table is an ordinary schema change.
    $app->put('config/tipi/translations.php', '<?php return ["states" => ["register_schema" => true]];');

    [$status, $output] = $app->artisan('schema:status');
    expect($status)->toBe(0, $output)
        ->and($output)->toContain('translation_states');

    foreach ([['schema:generate'], ['migrate', '--force'], ['schema:status']] as $command) {
        [$status, $output] = $app->artisan(...$command);
        expect($status)->toBe(0, $output);
    }

    expect(glob("{$app->path}/database/migrations/*.php"))->toHaveCount(2)
        ->and($database->query($tables)->fetchAll(PDO::FETCH_COLUMN))
        ->toBe(['dimensional_values', 'translation_states']);
});

it('needs no package table and no other connection with the default configuration and JSON storage', function (): void {
    // No config/tipi/translations.php: the package defaults.
    $app = TemporaryApplication::create([]);
    unlink("{$app->path}/config/tipi/translations.php");

    foreach ([['schema:generate'], ['migrate', '--force'], ['schema:status']] as $command) {
        [$status, $output] = $app->artisan(...$command);
        expect($status)->toBe(0, $output)
            ->and($output)->not->toMatch('/\btranslations\b|\btranslation_states\b|\bdimensional_values\b/');
    }

    $database = new PDO("sqlite:{$app->path}/database/database.sqlite");
    $database->exec(<<<'SQL'
        INSERT INTO json_articles (id, title) VALUES (1, '{"locale:en": "Saperavi"}');
        SQL);

    expect($database->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name IN ('translations', 'translation_states', 'dimensional_values')")->fetchAll(PDO::FETCH_COLUMN))->toBe([]);

    foreach (['uncached', 'cached'] as $state) {
        $plain = $app->probe('/plain');
        $json = $app->probe('/json/1');

        // A request without translatable models opens no connection; one
        // reading JSON translations opens only the model's.
        expect($plain['body'])->toBe('plain', $state)
            ->and($plain['connections'])->toBe([])
            ->and($json['body'])->toBe('Saperavi')
            ->and($json['connections'])->toBe(['sqlite'])
            ->and($json['config_resolved_by_request'])->toBeFalse()
            ->and($json['schema_classes'])->toBe([])
            ->and($json['config']['states.register_schema'])->toBeFalse();

        $app->artisan('config:cache');
    }
});

<?php

declare(strict_types=1);

namespace Tipi\Translations\Tests\Support;

use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;
use Tipi\Translations\Tests\TestCase;

/**
 * A minimal Laravel application in a temporary directory, with DB Schema,
 * Localization, content-dimensions and this package as its only packages, run in separate
 * processes: its configuration files, "php artisan" and a probe that
 * handles one HTTP request and reports what the request loaded.
 *
 * The application declares the fixture tables by discovering
 * tests/Fixtures/Schemas, and stores its data in an SQLite file.
 */
final class TemporaryApplication
{
    private function __construct(public readonly string $path) {}

    /**
     * @param  array<string, mixed>  $translations  The application's config/tipi/translations.php.
     * @param  array<string, mixed>|null  $contentDimensions  Its config/tipi/content-dimensions.php (null: none).
     */
    public static function create(array $translations, ?array $contentDimensions = null): self
    {
        $app = new self(TestCase::temporaryDirectory().'/app');
        $root = dirname(__DIR__, 2);

        foreach (['bootstrap/cache', 'config/tipi', 'database/migrations', 'database/schemas', 'routes', 'storage/framework/cache', 'storage/framework/views', 'storage/logs'] as $directory) {
            File::ensureDirectoryExists("{$app->path}/{$directory}");
        }

        $app->put('bootstrap/app.php', <<<PHP
            <?php

            require '{$root}/vendor/autoload.php';

            return Illuminate\Foundation\Application::configure(basePath: dirname(__DIR__))
                ->withRouting(web: __DIR__.'/../routes/web.php')
                ->withProviders([
                    Tipi\DbSchema\DbSchemaServiceProvider::class,
                    Tipi\Localization\LocalizationServiceProvider::class,
                    Tipi\ContentDimensions\ContentDimensionsServiceProvider::class,
                    Tipi\Translations\TranslationsServiceProvider::class,
                ], withBootstrapProviders: false)
                ->withMiddleware()
                ->withExceptions()
                ->create();
            PHP);

        $app->put('artisan', <<<'PHP'
            <?php

            $app = require __DIR__.'/bootstrap/app.php';

            exit($app->handleCommand(new Symfony\Component\Console\Input\ArgvInput));
            PHP);

        $app->put('routes/web.php', <<<'PHP'
            <?php

            use Illuminate\Support\Facades\Route;
            use Tipi\Translations\Tests\Fixtures\Models\JsonArticle;
            use Tipi\Translations\Tests\Fixtures\Models\SharedArticle;

            Route::get('/plain', fn () => 'plain');
            Route::get('/json/{id}', fn (int $id) => JsonArticle::query()->findOrFail($id)->title);
            Route::get('/shared/{id}', fn (int $id) => SharedArticle::withTranslations()->findOrFail($id)->title);
            PHP);

        $app->put('probe.php', <<<'PHP'
            <?php

            $app = require __DIR__.'/bootstrap/app.php';
            $kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
            $response = $kernel->handle(Illuminate\Http\Request::create($argv[1]));

            $loaded = array_values(array_filter(
                get_declared_classes(),
                fn (string $class): bool => (str_starts_with($class, 'Tipi\\DbSchema\\') && $class !== Tipi\DbSchema\DbSchemaServiceProvider::class)
                    || str_starts_with($class, 'Tipi\\Translations\\Schemas\\')
                    || str_starts_with($class, 'Tipi\\ContentDimensions\\Schemas\\'),
            ));
            $resolved = $app->resolved(Tipi\Translations\Config\TranslationsConfig::class);
            $dimensionsResolved = $app->resolved(Tipi\ContentDimensions\Config\ContentDimensionsConfig::class);
            $connections = array_keys($app['db']->getConnections());

            try {
                $config = $app->make(Tipi\Translations\Config\TranslationsConfig::class);
            } catch (Throwable $exception) {
                echo json_encode(['status' => $response->getStatusCode(), 'error' => $exception->getMessage()], JSON_THROW_ON_ERROR);

                exit;
            }

            echo json_encode([
                'cached' => $app->configurationIsCached(),
                'status' => $response->getStatusCode(),
                'body' => $response->getContent(),
                'config_resolved_by_request' => $resolved,
                'content_dimensions_config_resolved_by_request' => $dimensionsResolved,
                'config' => [
                    'states.register_schema' => $config->states->registerSchema,
                    'states.model' => $config->states->model,
                    'states.status_enum' => $config->states->statusEnum,
                    'polymorphic.key_type' => $config->polymorphic->keyType?->value,
                ],
                'schema_classes' => $loaded,
                'registry_resolved' => $app->resolved(Tipi\DbSchema\SchemaRegistry::class),
                'connections' => $connections,
            ], JSON_THROW_ON_ERROR);
            PHP);

        $app->put('config/app.php', "<?php\n\nreturn ['key' => 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=', 'env' => 'production', 'debug' => true];\n");
        $app->put('config/database.php', "<?php\n\nreturn ['default' => 'sqlite', 'connections' => ['sqlite' => ['driver' => 'sqlite', 'database' => database_path('database.sqlite'), 'prefix' => '', 'foreign_key_constraints' => true]], 'migrations' => ['table' => 'migrations']];\n");
        $app->put('config/session.php', "<?php\n\nreturn ['driver' => 'array'];\n");
        $app->put('config/tipi/db-schema.php', '<?php return '.var_export(['discover' => ["{$root}/tests/Fixtures/Schemas" => 'Tipi\\Translations\\Tests\\Fixtures\\Schemas']], true).";\n");
        $app->put('config/tipi/translations.php', '<?php return '.var_export($translations, true).";\n");

        if ($contentDimensions !== null) {
            $app->put('config/tipi/content-dimensions.php', '<?php return '.var_export($contentDimensions, true).";\n");
        }
        $app->put('database/database.sqlite', '');

        return $app;
    }

    /**
     * @return array{0: int, 1: string} The exit code and the output.
     */
    public function artisan(string ...$arguments): array
    {
        $process = new Process([PHP_BINARY, 'artisan', ...$arguments, '--no-interaction'], $this->path);
        $process->run();

        return [(int) $process->getExitCode(), $process->getOutput().$process->getErrorOutput()];
    }

    /**
     * Handle one GET request in a new process.
     *
     * @return array<string, mixed>
     */
    public function probe(string $uri): array
    {
        $process = new Process([PHP_BINARY, 'probe.php', $uri], $this->path);
        $process->mustRun();

        return json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
    }

    public function put(string $file, string $contents): void
    {
        File::put("{$this->path}/{$file}", $contents);
    }
}

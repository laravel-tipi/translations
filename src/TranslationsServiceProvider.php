<?php

declare(strict_types=1);

namespace Tipi\Translations;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Foundation\CachesConfiguration;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;
use Tipi\ContentDimensions\DimensionRegistry;
use Tipi\DbSchema\SchemaRegistry;
use Tipi\Translations\Attributes\Translatable;
use Tipi\Translations\Commands\PruneOrphanedTranslationsCommand;
use Tipi\Translations\Commands\UpgradeTranslationsCommand;
use Tipi\Translations\Config\PolymorphicConfig;
use Tipi\Translations\Config\StatesConfig;
use Tipi\Translations\Config\TranslationsConfig;
use Tipi\Translations\Contracts\FallbackPolicy;
use Tipi\Translations\Exceptions\InvalidTranslationsConfigurationException;

/**
 * Registers the package lazily: the configuration is validated when it is
 * first needed, and the schemas are registered only when a schema:*
 * command resolves DB Schema's registry.
 */
final class TranslationsServiceProvider extends PackageServiceProvider
{
    public const string CONFIG = 'tipi.translations';

    /**
     * Option groups merged key by key with the package defaults.
     */
    private const array NESTED_GROUPS = ['states', 'polymorphic'];

    public function configurePackage(Package $package): void
    {
        $package
            ->name('translations')
            ->hasConfigFile('tipi/translations')
            ->hasCommands([PruneOrphanedTranslationsCommand::class, UpgradeTranslationsCommand::class]);
    }

    public function packageRegistered(): void
    {
        $this->mergeNestedConfigGroups();
        $this->registerConfiguration();
        $this->registerServices();
        $this->registerSchemas();
    }

    /**
     * Laravel merges the package configuration one level deep, so an
     * application that overrides a single option of a group would lose the
     * group's other options. The groups are merged key by key; a group that
     * is not an array is left as configured, for TranslationsConfig to
     * report. A cached configuration was merged before it was cached.
     */
    private function mergeNestedConfigGroups(): void
    {
        if ($this->app instanceof CachesConfiguration && $this->app->configurationIsCached()) {
            return;
        }

        $config = $this->app->make(Repository::class);
        $defaults = require $this->package->basePath('/../config/tipi/translations.php');

        foreach (self::NESTED_GROUPS as $group) {
            $key = self::CONFIG.'.'.$group;
            $configured = $config->get($key);

            if (is_array($configured)) {
                $config->set($key, array_replace($defaults[$group], $configured));
            }
        }
    }

    /**
     * The configuration objects, validated when first resolved. The groups
     * are the root object's own instances.
     */
    private function registerConfiguration(): void
    {
        $this->app->singleton(TranslationsConfig::class, static function (Application $app): TranslationsConfig {
            $config = $app->make(Repository::class)->get(self::CONFIG);

            if (! is_array($config)) {
                throw InvalidTranslationsConfigurationException::invalid('', 'an array', $config);
            }

            return TranslationsConfig::fromArray($config);
        });

        $this->app->singleton(StatesConfig::class, static fn (Application $app): StatesConfig => $app->make(TranslationsConfig::class)->states);
        $this->app->singleton(PolymorphicConfig::class, static fn (Application $app): PolymorphicConfig => $app->make(TranslationsConfig::class)->polymorphic);
    }

    private function registerServices(): void
    {
        // Scoped like the Localization services they read: reset for every
        // request and queued job.
        $this->app->scopedIf(FallbackPolicy::class, ContextFallbackPolicy::class);
        $this->app->scoped(TranslationLocales::class);

        // The locale dimension, registered with every (scoped) registry.
        $this->callAfterResolving(DimensionRegistry::class, static function (DimensionRegistry $registry, Application $app): void {
            if (! $registry->has(Translatable::DIMENSION)) {
                $registry->register($app->make(LocaleDimension::class));
            }
        });
    }

    /**
     * The states table, registered with DB Schema when one of its commands
     * resolves the registry; ordinary requests never run this. The key
     * type picks the schema variant.
     */
    private function registerSchemas(): void
    {
        $this->callAfterResolving(SchemaRegistry::class, static function (SchemaRegistry $registry, Application $app): void {
            $config = $app->make(TranslationsConfig::class);
            $keyType = $config->polymorphic->resolvedKeyType();

            if ($config->states->registerSchema) {
                $registry->register($keyType->stateSchema());
            }
        });
    }
}

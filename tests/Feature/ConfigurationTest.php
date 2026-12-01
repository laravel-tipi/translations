<?php

declare(strict_types=1);

use Tipi\Translations\Config\PolymorphicConfig;
use Tipi\Translations\Config\SharedTableConfig;
use Tipi\Translations\Config\StatesConfig;
use Tipi\Translations\Config\TranslationsConfig;
use Tipi\Translations\Exceptions\InvalidTranslationsConfigurationException;
use Tipi\Translations\Exceptions\TranslationException;
use Tipi\Translations\Models\Translation;
use Tipi\Translations\Models\TranslationState;
use Tipi\Translations\Support\MorphKeyType;
use Tipi\Translations\Tests\Fixtures\Enums\TranslationStatus;
use Tipi\Translations\Tests\Fixtures\Models\WineTranslation;
use Tipi\Translations\TranslationsServiceProvider;

/*
 | tipi.translations: the published defaults, partial overrides of nested
 | groups, and strict validation without casting.
 */

/**
 * The configuration as the provider merges it for an application whose
 * config/tipi/translations.php returns $published.
 *
 * @param  array<string, mixed>  $published
 */
function mergedConfiguration(array $published): TranslationsConfig
{
    config()->set('tipi.translations', $published);

    // Registering the provider again merges config/tipi/translations.php,
    // as booting an application does.
    app()->register(TranslationsServiceProvider::class, force: true);
    app()->forgetInstance(TranslationsConfig::class);

    return resolve(TranslationsConfig::class);
}

it('defaults to no package tables, the package models and Laravel\'s morph key type', function (): void {
    $config = resolve(TranslationsConfig::class);

    expect($config->shared->registerSchema)->toBeFalse()
        ->and($config->shared->model)->toBe(Translation::class)
        ->and($config->states->registerSchema)->toBeFalse()
        ->and($config->states->model)->toBe(TranslationState::class)
        ->and($config->states->statusEnum)->toBeNull()
        ->and($config->polymorphic->keyType)->toBeNull()
        ->and($config->polymorphic->resolvedKeyType())->toBe(MorphKeyType::Int);
});

it('binds each group as the root object\'s own instance', function (): void {
    $config = resolve(TranslationsConfig::class);

    expect(resolve(SharedTableConfig::class))->toBe($config->shared)
        ->and(resolve(StatesConfig::class))->toBe($config->states)
        ->and(resolve(PolymorphicConfig::class))->toBe($config->polymorphic)
        ->and(resolve(TranslationsConfig::class))->toBe($config);
});

it('is validated when first resolved, not while the provider registers', function (): void {
    config()->set('tipi.translations.shared', 'translations');
    app()->register(TranslationsServiceProvider::class, force: true);
    app()->forgetInstance(TranslationsConfig::class);
    app()->forgetInstance(SharedTableConfig::class);

    expect(fn () => resolve(SharedTableConfig::class))
        ->toThrow(InvalidTranslationsConfigurationException::class, 'Invalid configuration [tipi.translations.shared]: expected an array, string given.');
});

it('merges partial overrides of nested groups with the defaults', function (): void {
    $config = mergedConfiguration([
        'shared' => ['register_schema' => true],
        'states' => ['status_enum' => TranslationStatus::class],
    ]);

    expect($config->shared->registerSchema)->toBeTrue()
        ->and($config->shared->model)->toBe(Translation::class)
        ->and($config->states->registerSchema)->toBeFalse()
        ->and($config->states->model)->toBe(TranslationState::class)
        ->and($config->states->statusEnum)->toBe(TranslationStatus::class)
        ->and($config->polymorphic->keyType)->toBeNull();
});

it('reads every option', function (): void {
    $config = mergedConfiguration([
        'shared' => ['register_schema' => false, 'model' => WineTranslation::class],
        'states' => ['register_schema' => false, 'model' => TranslationState::class, 'status_enum' => TranslationStatus::class],
        'polymorphic' => ['key_type' => 'string'],
    ]);

    expect($config->shared->model)->toBe(WineTranslation::class)
        ->and($config->states->registerSchema)->toBeFalse()
        ->and($config->polymorphic->keyType)->toBe(MorphKeyType::String)
        ->and($config->polymorphic->resolvedKeyType())->toBe(MorphKeyType::String);
});

it('rejects invalid values without casting them', function (array $published, string $message): void {
    expect(fn () => mergedConfiguration($published))->toThrow(InvalidTranslationsConfigurationException::class, $message);
})->with([
    'unknown root key' => [['tables' => []], 'Unknown configuration key [tipi.translations.tables], expected one of: shared, states, polymorphic.'],
    'unknown group key' => [['shared' => ['table' => 'translations']], 'Unknown configuration key [tipi.translations.shared.table], expected one of: register_schema, model.'],
    'group not an array' => [['states' => null], 'Invalid configuration [tipi.translations.states]: expected an array, null given.'],
    'integer for a boolean' => [['shared' => ['register_schema' => 1]], 'Invalid configuration [tipi.translations.shared.register_schema]: expected a boolean, int given.'],
    'string for a boolean' => [['states' => ['register_schema' => 'false']], 'Invalid configuration [tipi.translations.states.register_schema]: expected a boolean, string given.'],
    'model of another base' => [['shared' => ['model' => TranslationState::class]], 'Invalid configuration [tipi.translations.shared.model]: expected a class extending ['.Translation::class.'], string given.'],
    'missing model class' => [['states' => ['model' => 'App\\Models\\Missing']], 'Invalid configuration [tipi.translations.states.model]: expected a class extending ['.TranslationState::class.'], string given.'],
    'status class that is no enum' => [['states' => ['status_enum' => stdClass::class]], 'Invalid configuration [tipi.translations.states.status_enum]: expected a backed enum class or null, string given.'],
    'unknown key type' => [['polymorphic' => ['key_type' => 'bigint']], 'Invalid configuration [tipi.translations.polymorphic.key_type]: expected null or one of "int", "uuid", "ulid", "string", string given.'],
    'key type of another case' => [['polymorphic' => ['key_type' => 'UUID']], 'Invalid configuration [tipi.translations.polymorphic.key_type]: expected null or one of "int", "uuid", "ulid", "string", string given.'],
    'key type as an enum case' => [['polymorphic' => ['key_type' => MorphKeyType::Uuid]], 'expected null or one of "int", "uuid", "ulid", "string", '.MorphKeyType::class.' given.'],
]);

it('rejects a configuration that is not an array', function (): void {
    config()->set('tipi.translations', 'translations');
    app()->forgetInstance(TranslationsConfig::class);

    resolve(TranslationsConfig::class);
})->throws(InvalidTranslationsConfigurationException::class, 'Invalid configuration [tipi.translations]: expected an array, string given.');

it('reports configuration errors as package exceptions', function (): void {
    expect(new ReflectionClass(InvalidTranslationsConfigurationException::class))
        ->isSubclassOf(InvalidArgumentException::class)->toBeTrue()
        ->isSubclassOf(TranslationException::class)->toBeTrue();
});

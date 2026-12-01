<?php

declare(strict_types=1);

namespace Tipi\Translations\Config;

use BackedEnum;
use Tipi\Translations\Concerns\ValidatesConfiguration;
use Tipi\Translations\Exceptions\InvalidTranslationsConfigurationException;
use Tipi\Translations\Models\TranslationState;

/**
 * Translation states (tipi.translations.states).
 */
final readonly class StatesConfig
{
    use ValidatesConfiguration;

    private const array KEYS = ['register_schema', 'model', 'status_enum'];

    /**
     * @param  bool  $registerSchema  Register the table's schema with laravel-tipi/db-schema.
     * @param  class-string<TranslationState>  $model
     * @param  class-string<BackedEnum>|null  $statusEnum  Null when statuses are not used.
     */
    private function __construct(
        public bool $registerSchema,
        public string $model,
        public ?string $statusEnum,
    ) {}

    /**
     * @param  array<array-key, mixed>  $config
     *
     * @throws InvalidTranslationsConfigurationException
     */
    public static function fromArray(array $config): self
    {
        self::assertKnownKeys($config, 'states', self::KEYS);

        return new self(
            registerSchema: self::boolValue($config['register_schema'] ?? null, 'states.register_schema'),
            model: self::subclassOf($config['model'] ?? null, 'states.model', TranslationState::class),
            statusEnum: self::nullableBackedEnum($config['status_enum'] ?? null, 'states.status_enum'),
        );
    }
}

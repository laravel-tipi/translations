<?php

declare(strict_types=1);

namespace Tipi\Translations\Config;

use Illuminate\Database\Schema\Builder;
use Tipi\Translations\Concerns\ValidatesConfiguration;
use Tipi\Translations\Exceptions\InvalidTranslationsConfigurationException;
use Tipi\Translations\Support\MorphKeyType;

/**
 * The keys of the polymorphic tables, shared translations and translation
 * states (tipi.translations.polymorphic).
 */
final readonly class PolymorphicConfig
{
    use ValidatesConfiguration;

    private const array KEYS = ['key_type'];

    /**
     * @param  MorphKeyType|null  $keyType  Null follows Laravel's default morph key type.
     */
    private function __construct(
        public ?MorphKeyType $keyType,
    ) {}

    /**
     * @param  array<array-key, mixed>  $config
     *
     * @throws InvalidTranslationsConfigurationException
     */
    public static function fromArray(array $config): self
    {
        self::assertKnownKeys($config, 'polymorphic', self::KEYS);

        $value = $config['key_type'] ?? null;
        $keyType = is_string($value) ? MorphKeyType::tryFrom($value) : null;

        if ($value !== null && $keyType === null) {
            throw InvalidTranslationsConfigurationException::invalid('polymorphic.key_type', 'null or one of "int", "uuid", "ulid", "string"', $value);
        }

        return new self(keyType: $keyType);
    }

    /**
     * The configured key type, or Laravel's default morph key type
     * (Schema::morphUsingUuids(), morphUsingUlids()) as it is now.
     */
    public function resolvedKeyType(): MorphKeyType
    {
        return $this->keyType ?? MorphKeyType::from(Builder::$defaultMorphKeyType);
    }
}

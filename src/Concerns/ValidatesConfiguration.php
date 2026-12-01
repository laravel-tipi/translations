<?php

declare(strict_types=1);

namespace Tipi\Translations\Concerns;

use BackedEnum;
use Tipi\Translations\Exceptions\InvalidTranslationsConfigurationException;

/**
 * Validation shared by the configuration objects. Values are checked,
 * never cast: a value of the wrong type is reported with its key instead
 * of being coerced into something that was not configured.
 *
 * @internal
 */
trait ValidatesConfiguration
{
    /**
     * @param  array<array-key, mixed>  $config
     * @param  list<string>  $allowed
     *
     * @throws InvalidTranslationsConfigurationException
     */
    private static function assertKnownKeys(array $config, string $prefix, array $allowed): void
    {
        foreach (array_keys($config) as $key) {
            if (! in_array($key, $allowed, true)) {
                throw InvalidTranslationsConfigurationException::unknownKey(ltrim("{$prefix}.{$key}", '.'), $allowed);
            }
        }
    }

    /**
     * @return array<array-key, mixed>
     *
     * @throws InvalidTranslationsConfigurationException
     */
    private static function arrayValue(mixed $value, string $key): array
    {
        return is_array($value) ? $value : throw InvalidTranslationsConfigurationException::invalid($key, 'an array', $value);
    }

    /**
     * @throws InvalidTranslationsConfigurationException
     */
    private static function boolValue(mixed $value, string $key): bool
    {
        return is_bool($value) ? $value : throw InvalidTranslationsConfigurationException::invalid($key, 'a boolean', $value);
    }

    /**
     * @template T of object
     *
     * @param  class-string<T>  $base
     * @return class-string<T>
     *
     * @throws InvalidTranslationsConfigurationException
     */
    private static function subclassOf(mixed $value, string $key, string $base): string
    {
        return is_string($value) && is_a($value, $base, true)
            ? $value
            : throw InvalidTranslationsConfigurationException::invalid($key, "a class extending [{$base}]", $value);
    }

    /**
     * @return class-string<BackedEnum>|null
     *
     * @throws InvalidTranslationsConfigurationException
     */
    private static function nullableBackedEnum(mixed $value, string $key): ?string
    {
        return $value === null || (is_string($value) && is_subclass_of($value, BackedEnum::class))
            ? $value
            : throw InvalidTranslationsConfigurationException::invalid($key, 'a backed enum class or null', $value);
    }
}

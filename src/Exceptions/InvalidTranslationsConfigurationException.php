<?php

declare(strict_types=1);

namespace Tipi\Translations\Exceptions;

use InvalidArgumentException;

/**
 * The package configuration (tipi.translations) is malformed. Thrown when
 * the configuration is first used, never while the application boots.
 */
final class InvalidTranslationsConfigurationException extends InvalidArgumentException implements TranslationException
{
    public const string ROOT = 'tipi.translations';

    /**
     * @param  string  $key  The offending key below the root, or '' for the root itself.
     */
    public static function invalid(string $key, string $expectation, mixed $value): self
    {
        return new self('Invalid configuration ['.self::key($key)."]: expected {$expectation}, ".get_debug_type($value).' given.');
    }

    public static function moved(string $key, string $to): self
    {
        return new self('Configuration ['.self::key($key)."] was removed: configure [{$to}] instead.");
    }

    /**
     * @param  list<string>  $allowed
     */
    public static function unknownKey(string $key, array $allowed): self
    {
        return new self('Unknown configuration key ['.self::key($key).'], expected one of: '.implode(', ', $allowed).'.');
    }

    private static function key(string $key): string
    {
        return $key === '' ? self::ROOT : self::ROOT.'.'.$key;
    }
}

<?php

declare(strict_types=1);

namespace Tipi\Translations\Support;

use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Tipi\Translations\Exceptions\InvalidTranslatableModelException;
use Tipi\Translations\Schemas;

/**
 * The type of the translatable_id column of the package's polymorphic
 * tables (shared translations and translation states), set by
 * [tipi.translations.polymorphic.key_type].
 *
 * - int, uuid, ulid: the column has the keys' native type. Every model
 *   using the tables must have keys of that type.
 * - string: a string column, for applications whose translatable models
 *   mix integer, UUID, ULID or other string keys. Keys are stored and
 *   compared as strings.
 *
 * The schemas and the polymorphic relations both read it, so change it
 * only together with the tables' columns.
 */
enum MorphKeyType: string
{
    case Int = 'int';
    case Uuid = 'uuid';
    case Ulid = 'ulid';
    case String = 'string';

    /**
     * The longest key the string column holds.
     */
    public const int STRING_LENGTH = 64;

    /**
     * The package's schema of the shared translations table for this key type.
     *
     * @return class-string<Schemas\TranslationColumns>
     */
    public function translationSchema(): string
    {
        return match ($this) {
            self::Int => Schemas\IntegerKeyTranslationSchema::class,
            self::Uuid => Schemas\UuidKeyTranslationSchema::class,
            self::Ulid => Schemas\UlidKeyTranslationSchema::class,
            self::String => Schemas\StringKeyTranslationSchema::class,
        };
    }

    /**
     * The package's schema of the translation states table for this key type.
     *
     * @return class-string<Schemas\TranslationStateColumns>
     */
    public function stateSchema(): string
    {
        return match ($this) {
            self::Int => Schemas\IntegerKeyTranslationStateSchema::class,
            self::Uuid => Schemas\UuidKeyTranslationStateSchema::class,
            self::Ulid => Schemas\UlidKeyTranslationStateSchema::class,
            self::String => Schemas\StringKeyTranslationStateSchema::class,
        };
    }

    /**
     * Whether the model's key type fits the column. Checked when the
     * relation is built, so a mismatch fails before any query.
     *
     * @internal
     */
    public function ensureSupports(Model $model): void
    {
        $integer = in_array($model->getKeyType(), ['int', 'integer'], true);

        $supported = match ($this) {
            self::Int => $integer,
            self::Uuid, self::Ulid => ! $integer,
            self::String => true,
        };

        if (! $supported) {
            throw InvalidTranslatableModelException::unsupportedKey(
                $model::class,
                "its [{$model->getKeyType()}] keys do not fit the [{$this->value}] translatable_id column",
            );
        }
    }

    /**
     * Whether the model's key value fits the column, checked when the
     * relation is built: databases would otherwise reject it, find
     * nothing, or store it silently.
     *
     * @internal
     */
    public function ensureKey(Model $model): void
    {
        $key = $model->getKey();

        $valid = match ($this) {
            self::Int => is_int($key) || (is_string($key) && ctype_digit($key)),
            self::Uuid => is_string($key) && Str::isUuid($key),
            self::Ulid => is_string($key) && Str::isUlid($key),
            self::String => (is_int($key) || is_string($key)) && $key !== '' && strlen((string) $key) <= self::STRING_LENGTH,
        };

        if (! $valid) {
            $shown = is_int($key) || is_string($key) ? (string) $key : get_debug_type($key);

            throw InvalidTranslatableModelException::unsupportedKey(
                $model::class,
                "the key [{$shown}] does not fit the [{$this->value}] translatable_id column",
            );
        }
    }

    /**
     * The owner's key, as SQL comparable with the translatable_id column.
     *
     * @param  string  $column  the wrapped key column
     *
     * @internal
     */
    public function ownerKeySql(Connection $connection, string $column): string
    {
        if ($this !== self::String) {
            return $column;
        }

        return match ($connection->getDriverName()) {
            'mysql' => "cast({$column} as char)".self::collation($connection),
            'pgsql' => "({$column})::text",
            default => "cast({$column} as text)",
        };
    }

    /**
     * MySQL casts to the connection's character set: compare in the
     * configured collation, like the tables' string columns.
     */
    private static function collation(Connection $connection): string
    {
        $collation = $connection->getConfig('collation');

        return is_string($collation) && preg_match('/^utf8mb4_[a-z0-9_]+$/', $collation) === 1 ? " collate {$collation}" : '';
    }
}

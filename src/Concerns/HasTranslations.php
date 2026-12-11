<?php

declare(strict_types=1);

namespace Tipi\Translations\Concerns;

use Closure;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use LogicException;
use Tipi\ContentDimensions\Coordinate;
use Tipi\ContentDimensions\DimensionRegistry;
use Tipi\ContentDimensions\Exceptions\DimensionalLockException;
use Tipi\ContentDimensions\Exceptions\MissingDimensionalValueException;
use Tipi\Support\Locale;
use Tipi\Translations\Attributes\Translatable;
use Tipi\Translations\Config\PolymorphicConfig;
use Tipi\Translations\Contracts\TranslatableModel;
use Tipi\Translations\Exceptions\AttributeNotTranslatableException;
use Tipi\Translations\Exceptions\MissingTranslationException;
use Tipi\Translations\Exceptions\TranslationLockException;
use Tipi\Translations\ResolvedTranslation;
use Tipi\Translations\Support\MorphKeyType;
use Tipi\Translations\Support\StringKeyMorphMany;
use Tipi\Translations\Support\TranslatableAttributes;
use Tipi\Translations\TranslationLocales;

/**
 * The translation vocabulary on top of laravel-tipi/content-dimensions.
 * Use HasJsonTranslations, HasTableTranslations or
 * HasSharedTableTranslations, which add it to a content-dimensions storage.
 *
 * Every method addresses the locale dimension; the other dimensions an
 * attribute varies by come from the current context. Reads and queries
 * are exact unless $fallback is true. Storage, fallback, dirty tracking,
 * the save lifecycle, locking and queries are content-dimensions'.
 *
 * @mixin Model
 *
 * @phpstan-require-implements TranslatableModel
 */
trait HasTranslations
{
    /*
     | Declaration
     */

    /**
     * @return list<string>
     */
    public function getTranslatableAttributes(): array
    {
        return array_keys(TranslatableAttributes::of(static::class));
    }

    public function isTranslatableAttribute(string $attribute): bool
    {
        return isset(TranslatableAttributes::of(static::class)[$attribute]);
    }

    /*
     | Explicit reading
     */

    public function getTranslation(string $attribute, string|Locale|null $locale = null, bool $fallback = false): mixed
    {
        $this->ensureTranslatable($attribute);

        return $this->getDimensionalValue($attribute, $this->translationAt($locale), $fallback);
    }

    public function getTranslationOrFail(string $attribute, string|Locale|null $locale = null, bool $fallback = false): mixed
    {
        $this->ensureTranslatable($attribute);
        $at = $this->translationAt($locale);

        try {
            return $this->getDimensionalValueOrFail($attribute, $at, $fallback);
        } catch (MissingDimensionalValueException) {
            throw new MissingTranslationException(static::class, $this->getKey(), $attribute, $at[Translatable::DIMENSION], $fallback);
        }
    }

    public function resolveTranslation(string $attribute, string|Locale|null $locale = null): ResolvedTranslation
    {
        $this->ensureTranslatable($attribute);
        $code = $this->translationLocales()->code($locale);
        $resolved = $this->resolveDimensionalValue($attribute, [Translatable::DIMENSION => $code]);

        return new ResolvedTranslation($attribute, $code, $resolved->source?->get(Translatable::DIMENSION), $resolved->value);
    }

    public function hasTranslation(string $attribute, string|Locale|null $locale = null): bool
    {
        return $this->getTranslation($attribute, $locale) !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function getTranslations(string|Locale|null $locale = null): array
    {
        $at = $this->translationAt($locale);
        $values = [];

        foreach ($this->getTranslatableAttributes() as $attribute) {
            $value = $this->getDimensionalValue($attribute, $at);

            if ($value !== null) {
                $values[$attribute] = $value;
            }
        }

        return $values;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function getAllTranslations(): array
    {
        return $this->translationsByLocale($this->getDimensionalValues());
    }

    /**
     * @return list<string>
     */
    public function getTranslatedLocales(): array
    {
        return array_keys($this->getAllTranslations());
    }

    /**
     * Unsaved changes: locale => attribute => value (null removes it).
     * Like getDirty(), it still includes the changes a save is writing
     * while its "created", "updated" and "saved" listeners run.
     *
     * @return array<string, array<string, mixed>>
     */
    public function getDirtyTranslations(): array
    {
        return $this->translationsByLocale($this->getDirtyDimensionalValues());
    }

    /*
     | Writing
     */

    public function setTranslation(string $attribute, string|Locale $locale, mixed $value): static
    {
        $this->ensureTranslatable($attribute);

        return $this->setDimensionalValue($attribute, $this->translationAt($locale), $value);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public function setTranslations(string|Locale $locale, array $values): static
    {
        $at = $this->translationAt($locale);

        foreach (array_keys($values) as $attribute) {
            $this->ensureTranslatable((string) $attribute);
        }

        foreach ($values as $attribute => $value) {
            $this->setDimensionalValue((string) $attribute, $at, $value);
        }

        return $this;
    }

    /**
     * @param  array<string, array<string, mixed>>  $translations
     */
    public function fillTranslations(array $translations): static
    {
        $changes = [];

        foreach ($translations as $locale => $values) {
            $at = $this->translationAt((string) $locale);

            if (! is_array($values)) {
                throw new InvalidArgumentException("Translations for locale [{$locale}] must be an array of attribute values.");
            }

            foreach ($values as $attribute => $value) {
                $this->ensureTranslatable((string) $attribute);
                $changes[] = [(string) $attribute, $at, $value];
            }
        }

        foreach ($changes as [$attribute, $at, $value]) {
            $this->setDimensionalValue($attribute, $at, $value);
        }

        return $this;
    }

    public function forgetTranslation(string $attribute, string|Locale $locale): static
    {
        return $this->setTranslation($attribute, $locale, null);
    }

    public function forgetTranslations(string|Locale $locale): static
    {
        $at = $this->translationAt($locale);

        foreach ($this->getTranslatableAttributes() as $attribute) {
            $this->setDimensionalValue($attribute, $at, null);
        }

        return $this;
    }

    /**
     * Copy the values of one locale to another, in every context (each
     * market's bottle name, say), for the next save. Values already in the
     * target locale are kept unless $overwrite.
     *
     *     $wine->copyTranslations(from: 'de', to: 'de-AT')->save();
     *
     * @param  list<string>|null  $attributes  Null for every translatable attribute.
     */
    public function copyTranslations(string|Locale $from, string|Locale $to, ?array $attributes = null, bool $overwrite = false): static
    {
        $attributes ??= $this->getTranslatableAttributes();

        foreach ($attributes as $attribute) {
            $this->ensureTranslatable($attribute);
        }

        return $this->copyDimensionalValues($this->translationAt($from), $this->translationAt($to), $attributes, $overwrite);
    }

    /**
     * Read, decide and write without lost updates: see
     * lockDimensionalValuesForUpdate(). Translation states are read again
     * too, with locking reads.
     *
     * @template TReturn
     *
     * @param  Closure(static): TReturn  $callback
     * @return TReturn
     */
    public function lockTranslationsForUpdate(Closure $callback): mixed
    {
        if ($this->exists && ($this->getDirtyDimensionalValues() !== [] || (method_exists($this, 'hasPendingDimensionalExtensionWrites') && $this->hasPendingDimensionalExtensionWrites()))) {
            throw new LogicException('Save or discard the unsaved translation changes before locking the translations.');
        }

        try {
            return $this->lockDimensionalValuesForUpdate($callback);
        } catch (DimensionalLockException $exception) {
            throw new TranslationLockException(static::class, $this->getKey(), $exception->getPrevious() ?? $exception);
        }
    }

    /*
     | Query scopes
     */

    /**
     * Compare a translated value. Exact locale (the current locale by
     * default) unless $fallback is true. A null value with "=" or "!="
     * tests for a missing or present translation.
     *
     * Values are strings, finite numbers, backed enums or Stringable
     * objects. Numbers compare numerically: table storage by its column
     * types, JSON and shared storage when the stored JSON value is a
     * number.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function whereTranslation(
        Builder $query,
        string $attribute,
        string $operator,
        mixed $value,
        string|Locale|null $locale = null,
        bool $fallback = false,
    ): void {
        $this->ensureTranslatable($attribute);

        $query->whereDimensional($attribute, $operator, $value, $this->translationAt($locale), $fallback);
    }

    /**
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function orWhereTranslation(
        Builder $query,
        string $attribute,
        string $operator,
        mixed $value,
        string|Locale|null $locale = null,
        bool $fallback = false,
    ): void {
        $this->ensureTranslatable($attribute);

        $query->orWhereDimensional($attribute, $operator, $value, $this->translationAt($locale), $fallback);
    }

    /**
     * Models that have a value for the attribute in the exact locale.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function whereHasTranslation(Builder $query, string $attribute, string|Locale|null $locale = null): void
    {
        $this->ensureTranslatable($attribute);

        $query->whereHasDimensionalValue($attribute, $this->translationAt($locale));
    }

    /**
     * Models that have no value for the attribute in the exact locale.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function whereDoesntHaveTranslation(Builder $query, string $attribute, string|Locale|null $locale = null): void
    {
        $this->ensureTranslatable($attribute);

        $query->whereDoesntHaveDimensionalValue($attribute, $this->translationAt($locale));
    }

    /**
     * Order by a translated value. Missing values sort last in both
     * directions, on every database.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function orderByTranslation(
        Builder $query,
        string $attribute,
        string $direction = 'asc',
        string|Locale|null $locale = null,
        bool $fallback = false,
    ): void {
        $this->ensureTranslatable($attribute);

        $query->orderByDimensional($attribute, $direction, $this->translationAt($locale), $fallback);
    }

    /**
     * Translated values keyed by $key (the primary key by default), read
     * in one query without hydrating models.
     *
     * @param  Builder<static>  $query
     * @return Collection<array-key, mixed>
     */
    #[Scope]
    protected function pluckTranslation(
        Builder $query,
        string $attribute,
        ?string $key = null,
        string|Locale|null $locale = null,
        bool $fallback = false,
    ): Collection {
        $this->ensureTranslatable($attribute);

        return $query->pluckDimensional($attribute, $key, $this->translationAt($locale), $fallback);
    }

    /**
     * Eager load every stored translation: the value rows for table and
     * shared storage, nothing for JSON storage. withDimensionalValues()
     * loads only the rows that reads at the current context need.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function withTranslations(Builder $query): void
    {
        foreach ($this->dimensionalRowRelations() as $relation) {
            $query->with($relation);
        }
    }

    /*
     | Internals
     */

    /**
     * @internal
     */
    protected function translationLocales(): TranslationLocales
    {
        return app(TranslationLocales::class);
    }

    /**
     * The values a translation method addresses: the locale (the current
     * one when null), checked against Localization's registry.
     *
     * @return array<string, string>
     */
    private function translationAt(string|Locale|null $locale): array
    {
        return [Translatable::DIMENSION => $this->translationLocales()->code($locale)];
    }

    /**
     * Coordinate-keyed values regrouped by locale: the translatable
     * attributes' values at the current context, locales in display order,
     * attributes in declaration order.
     *
     * @param  array<string, array<string, mixed>>  $values  Coordinate key => attribute => value.
     * @return array<string, array<string, mixed>>
     */
    private function translationsByLocale(array $values): array
    {
        $translatable = TranslatableAttributes::of(static::class);
        $registry = app(DimensionRegistry::class);
        $translations = [];

        foreach ($values as $key => $attributes) {
            $coordinate = Coordinate::fromKey((string) $key);

            if (! $coordinate->has(Translatable::DIMENSION) || ! $this->isAtCurrentContext($coordinate, $registry)) {
                continue;
            }

            $locale = $coordinate->get(Translatable::DIMENSION);

            foreach ($attributes as $attribute => $value) {
                if (isset($translatable[$attribute])) {
                    $translations[$locale][$attribute] = $value;
                }
            }
        }

        foreach ($translations as $locale => $attributes) {
            $translations[$locale] = array_intersect_key(array_replace($translatable, $attributes), $attributes);
        }

        return $this->translationLocales()->sort($translations);
    }

    /**
     * Whether every dimension of the coordinate other than the locale has
     * its current value.
     */
    private function isAtCurrentContext(Coordinate $coordinate, DimensionRegistry $registry): bool
    {
        foreach ($coordinate->values() as $dimension => $value) {
            if ($dimension !== Translatable::DIMENSION && $registry->currentValue($dimension) !== $value) {
                return false;
            }
        }

        return true;
    }

    private function ensureTranslatable(string $attribute): void
    {
        if (! isset(TranslatableAttributes::of(static::class)[$attribute])) {
            throw new AttributeNotTranslatableException(static::class, $attribute);
        }
    }

    /**
     * A morphMany() to one of the package's polymorphic tables (translation
     * states), for the configured key type.
     *
     * @template TRelated of Model
     *
     * @param  class-string<TRelated>  $related
     * @return MorphMany<TRelated, $this>
     *
     * @internal
     */
    protected function translationMorphMany(string $related): MorphMany
    {
        $keyType = $this->translationMorphKeyType();
        $keyType->ensureSupports($this);

        // Before any query: some databases reject a key that does not fit
        // the column, others would find nothing or store it silently.
        if ($this->getKey() !== null) {
            $keyType->ensureKey($this);
        }

        if ($keyType !== MorphKeyType::String) {
            return $this->morphMany($related, 'translatable');
        }

        $instance = $this->newRelatedInstance($related);
        $table = $instance->getTable();

        return new StringKeyMorphMany($instance->newQuery(), $this, "{$table}.translatable_type", "{$table}.translatable_id", $this->getKeyName());
    }

    /**
     * The key type of the package's polymorphic tables.
     *
     * @internal
     */
    protected function translationMorphKeyType(): MorphKeyType
    {
        return resolve(PolymorphicConfig::class)->resolvedKeyType();
    }
}

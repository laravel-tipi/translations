<?php

declare(strict_types=1);

namespace Tipi\Translations\Contracts;

use Closure;
use Tipi\ContentDimensions\Contracts\DimensionalModel;
use Tipi\Localization\Exceptions\LocaleNotFoundException;
use Tipi\Support\Locale;
use Tipi\Translations\Exceptions\AttributeNotTranslatableException;
use Tipi\Translations\Exceptions\MissingTranslationException;
use Tipi\Translations\ResolvedTranslation;

/**
 * An Eloquent model with translatable attributes. Implemented by
 * HasJsonTranslations, HasTableTranslations and HasSharedTableTranslations.
 *
 * Translatable attributes are the attributes that vary by the locale
 * dimension of laravel-tipi/content-dimensions, so the model is a
 * DimensionalModel too, and its methods are available.
 *
 * Translation methods address the locale; every other dimension an
 * attribute varies by (a market, say) comes from the current context, like
 * $model->at(locale: 'ka'). For attributes that vary by the locale alone,
 * the locale is all there is.
 *
 * Reading:
 * - $model->name resolves the current locale with fallback;
 * - explicit methods return the exact stored value unless fallback is
 *   requested.
 *
 * A translation is missing when its value is null. Empty strings, 0 and
 * false are values and never trigger fallback.
 *
 * Writes are kept on the model until it is saved. They are written inside
 * Eloquent's save, with the model row, in one transaction. Translated
 * attributes take part in isDirty(), isClean() and wasChanged() like
 * columns. Reads include unsaved changes.
 *
 * Reads that name a locale, and every write, throw
 * LocaleNotFoundException for a locale that does not exist, and
 * AttributeNotTranslatableException for an unknown attribute.
 */
interface TranslatableModel extends DimensionalModel
{
    /**
     * @return list<string>
     */
    public function getTranslatableAttributes(): array;

    public function isTranslatableAttribute(string $attribute): bool;

    /**
     * The value for the locale (the current locale by default), or null
     * when it is missing. Exact unless $fallback is true, which tries the
     * fallback locales as well.
     *
     * @throws AttributeNotTranslatableException
     * @throws LocaleNotFoundException
     */
    public function getTranslation(string $attribute, string|Locale|null $locale = null, bool $fallback = false): mixed;

    /**
     * Like getTranslation(), but a missing value throws.
     *
     * @throws MissingTranslationException
     */
    public function getTranslationOrFail(string $attribute, string|Locale|null $locale = null, bool $fallback = false): mixed;

    /**
     * Resolve with fallback and report where the value came from.
     */
    public function resolveTranslation(string $attribute, string|Locale|null $locale = null): ResolvedTranslation;

    /**
     * Whether the locale (the current locale by default) has a value.
     */
    public function hasTranslation(string $attribute, string|Locale|null $locale = null): bool;

    /**
     * The values stored for one locale (the current locale by default):
     * attribute => value, without missing attributes.
     *
     * @return array<string, mixed>
     */
    public function getTranslations(string|Locale|null $locale = null): array;

    /**
     * Every stored value: locale => attribute => value, locales in display
     * order. Includes unsaved changes. Values of attributes that vary by
     * other dimensions too are those at the current context.
     *
     * @return array<string, array<string, mixed>>
     */
    public function getAllTranslations(): array;

    /**
     * Locales that have at least one value, in display order.
     *
     * @return list<string>
     */
    public function getTranslatedLocales(): array;

    /**
     * Set one value. Null removes it. Stored on save().
     */
    public function setTranslation(string $attribute, string|Locale $locale, mixed $value): static;

    /**
     * Set several values of one locale: attribute => value.
     *
     * @param  array<string, mixed>  $values
     */
    public function setTranslations(string|Locale $locale, array $values): static;

    /**
     * Set values of several locales: locale => attribute => value. Locales
     * and attributes that are not given are left untouched.
     *
     * @param  array<string, array<string, mixed>>  $translations
     */
    public function fillTranslations(array $translations): static;

    /**
     * Copy the values of one locale to another (start Austrian German from
     * German), for the next save. Values already in the target locale are
     * kept unless $overwrite.
     *
     * @param  list<string>|null  $attributes  Null for every translatable attribute.
     */
    public function copyTranslations(string|Locale $from, string|Locale $to, ?array $attributes = null, bool $overwrite = false): static;

    public function forgetTranslation(string $attribute, string|Locale $locale): static;

    /**
     * Remove every value of the locale.
     */
    public function forgetTranslations(string|Locale $locale): static;

    /**
     * Changes not saved yet: locale => attribute => value (null removes
     * it), locales in display order. Like getDirty(), it still lists the
     * changes being saved while "created", "updated" and "saved" listeners
     * run.
     *
     * @return array<string, array<string, mixed>>
     */
    public function getDirtyTranslations(): array;

    /**
     * Read, decide and write in one transaction: locks the model's row,
     * reads its translations again with locking reads, calls $callback
     * with the model and saves what it changed. When the callback or the
     * save throws, nothing is written and the callback's changes are
     * discarded.
     *
     * @template TReturn
     *
     * @param  Closure(static): TReturn  $callback
     * @return TReturn
     */
    public function lockTranslationsForUpdate(Closure $callback): mixed;
}

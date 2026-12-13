<?php

declare(strict_types=1);

namespace Tipi\Translations\Concerns;

use BackedEnum;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Tipi\ContentDimensions\Coordinate;
use Tipi\Support\Locale;
use Tipi\Translations\Attributes\Translatable;
use Tipi\Translations\Config\StatesConfig;
use Tipi\Translations\Exceptions\AttributeNotTranslatableException;
use Tipi\Translations\Exceptions\InvalidTranslatableModelException;
use Tipi\Translations\Models\TranslationState;
use Tipi\Translations\Support\TranslatableAttributes;

/**
 * Editorial state per translated locale: whether it is outdated, an
 * optional status (an application enum), unpublished drafts and what the
 * translations were made from (sources). Works with every storage.
 *
 * Kept in sync on save(): a locale whose translations changed is marked
 * current, a changed translation saved without a source loses its old
 * one, and a locale that lost all its values loses its state unless it
 * has drafts.
 *
 * A state covers every value of its locale, in any context: a change of
 * a bottle name at locale:ka|market:russia marks "ka" current. Drafts and
 * sources are per value: per attribute and locale, and for an attribute
 * that varies by other dimensions too, per context. Like translations,
 * their methods take the locale; the other dimensions come from the
 * current context. They are stored in the locale's state under the
 * attribute's name ("description"), followed by the rest of the
 * coordinate for such attributes ("bottle_name@market:russia").
 *
 * It takes part in save(), lockTranslationsForUpdate() and delete()
 * through content-dimensions' extension hooks (see "Building on this
 * package" in its README).
 *
 * @mixin Model
 */
trait HasTranslationStates
{
    /**
     * Draft and source changes not written yet: locale => kind
     * ("drafts", "sources") => state key => value (null removes). A draft
     * is stored as ['value' => …, 'source' => …]. See stateKey().
     *
     * @var array<string, array<string, array<string, mixed>>>
     */
    protected array $translationStateChanges = [];

    /**
     * Deleted with the model (not on soft delete), in one transaction.
     *
     * @return MorphMany<TranslationState, $this>
     */
    public function translationStates(): MorphMany
    {
        return $this->translationMorphMany(resolve(StatesConfig::class)->model);
    }

    public function getTranslationState(string|Locale $locale): ?TranslationState
    {
        $code = $this->translationLocales()->code($locale);

        return $this->getRelationValue('translationStates')->firstWhere('locale_code', $code);
    }

    public function isTranslationOutdated(string|Locale $locale): bool
    {
        return $this->getTranslationState($locale)?->isOutdated() === true;
    }

    /**
     * Mark the locale outdated. An already outdated locale keeps the time
     * it became outdated.
     */
    public function markTranslationOutdated(string|Locale $locale): TranslationState
    {
        $state = $this->translationStateFor($this->translationLocales()->code($locale));

        if ($state->outdated_at === null) {
            $state->outdated_at = now();
            $state = $this->saveTranslationState($state);
        }

        return $state;
    }

    public function markTranslationCurrent(string|Locale $locale): TranslationState
    {
        $state = $this->translationStateFor($this->translationLocales()->code($locale));

        if ($state->outdated_at !== null || ! $state->exists) {
            $state->outdated_at = null;
            $state = $this->saveTranslationState($state);
        }

        return $state;
    }

    /**
     * After changing the source text: mark every other translated locale
     * outdated.
     */
    public function markOtherTranslationsOutdated(string|Locale $source): void
    {
        $source = $this->translationLocales()->code($source);

        foreach ($this->localesWithTranslations() as $locale) {
            if ($locale !== $source) {
                $this->markTranslationOutdated($locale);
            }
        }
    }

    public function setTranslationStatus(string|Locale $locale, ?BackedEnum $status): TranslationState
    {
        $enum = TranslationState::statusEnum();

        if ($status !== null && $enum === null) {
            throw InvalidTranslatableModelException::invalidStatus('statuses are not configured ([tipi.translations.states.status_enum])');
        }

        if ($status !== null && ! $status instanceof $enum) {
            throw InvalidTranslatableModelException::invalidStatus(sprintf('expected an instance of [%s], got [%s]', $enum, $status::class));
        }

        $state = $this->translationStateFor($this->translationLocales()->code($locale));
        $state->status = $status;

        return $this->saveTranslationState($state);
    }

    /*
     | Drafts
     |
     | A draft is an unpublished value of an attribute in a locale: work in
     | progress kept beside the published value, with its own source (what
     | it was made from, see Sources). Reading translations ($model->name,
     | getTranslation(), fallback, queries, serialization) never sees
     | drafts, so an unfinished translation is never shown. Publishing a
     | draft is setting the translation (and its source) and forgetting the
     | draft, which the application does explicitly.
     */

    public function getTranslationDraft(string $attribute, string|Locale $locale): mixed
    {
        return $this->draftEntry($attribute, $locale)['value'] ?? null;
    }

    /**
     * What the draft was made from: the source given with it.
     */
    public function getTranslationDraftSource(string $attribute, string|Locale $locale): mixed
    {
        return $this->draftEntry($attribute, $locale)['source'] ?? null;
    }

    public function hasTranslationDraft(string $attribute, string|Locale $locale): bool
    {
        return $this->getTranslationDraft($attribute, $locale) !== null;
    }

    /**
     * The drafts of the locale in the current context.
     *
     * @return array<string, mixed> attribute => draft
     */
    public function getTranslationDrafts(string|Locale $locale): array
    {
        return array_filter(
            array_map(fn (mixed $entry): mixed => is_array($entry) ? ($entry['value'] ?? null) : null, $this->stateValues('drafts', $locale)),
            fn (mixed $value): bool => $value !== null,
        );
    }

    /**
     * Set a draft and what it was made from, written by the next save() in
     * its transaction. A null value removes the draft and its source.
     */
    public function setTranslationDraft(string $attribute, string|Locale $locale, mixed $value, mixed $source = null): static
    {
        return $this->changeStateValue('drafts', $attribute, $locale, $value === null ? null : ['value' => $value, 'source' => $source]);
    }

    public function forgetTranslationDraft(string $attribute, string|Locale $locale): static
    {
        return $this->setTranslationDraft($attribute, $locale, null);
    }

    /**
     * @return array{value?: mixed, source?: mixed}
     */
    private function draftEntry(string $attribute, string|Locale $locale): array
    {
        $entry = $this->stateValue('drafts', $attribute, $locale);

        return is_array($entry) ? $entry : [];
    }

    /*
     | Sources
     |
     | What the published translation was made from: any JSON value per
     | attribute and locale (a fingerprint of the source text, per segment,
     | a revision id), set by whoever translates and compared by them to
     | tell when the source changed since. Written like drafts.
     |
     | A source describes one value: when a save changes a translation
     | without setting its source, the source is forgotten, so it never
     | vouches for a value it wasn't recorded for.
     */

    public function getTranslationSource(string $attribute, string|Locale $locale): mixed
    {
        return $this->stateValue('sources', $attribute, $locale);
    }

    public function setTranslationSource(string $attribute, string|Locale $locale, mixed $value): static
    {
        return $this->changeStateValue('sources', $attribute, $locale, $value);
    }

    /**
     * Unsaved draft and source changes, in every context: locale => kind
     * => key => value, keyed as stored ("bottle_name@market:russia" for an
     * attribute that varies by other dimensions too).
     *
     * @return array<string, array<string, array<string, mixed>>>
     */
    public function getDirtyTranslationStates(): array
    {
        return $this->translationStateChanges;
    }

    private function stateValue(string $kind, string $attribute, string|Locale $locale): mixed
    {
        $code = $this->translationLocales()->code($locale);
        $key = $this->stateKey($attribute, $code);

        if (array_key_exists($key, $this->translationStateChanges[$code][$kind] ?? [])) {
            return $this->translationStateChanges[$code][$kind][$key];
        }

        return $this->getTranslationState($code)?->getAttribute($kind)[$key] ?? null;
    }

    /**
     * The values of the locale in the current context, in declaration
     * order (databases may reorder JSON keys).
     *
     * @return array<string, mixed> attribute => value
     */
    private function stateValues(string $kind, string|Locale $locale): array
    {
        $code = $this->translationLocales()->code($locale);
        $stored = array_replace($this->getTranslationState($code)?->getAttribute($kind) ?? [], $this->translationStateChanges[$code][$kind] ?? []);
        $values = [];

        foreach ($this->getTranslatableAttributes() as $attribute) {
            $value = $stored[$this->stateKey($attribute, $code)] ?? null;

            if ($value !== null) {
                $values[$attribute] = $value;
            }
        }

        return $values;
    }

    private function changeStateValue(string $kind, string $attribute, string|Locale $locale, mixed $value): static
    {
        $code = $this->translationLocales()->code($locale);

        $this->translationStateChanges[$code][$kind][$this->stateKey($attribute, $code)] = $value;

        return $this;
    }

    /**
     * Where a draft or source of the attribute is stored in the locale's
     * state: the attribute's name, followed for an attribute that varies
     * by other dimensions too by the rest of its coordinate in the current
     * context ("bottle_name@market:russia").
     */
    private function stateKey(string $attribute, string $locale): string
    {
        if (! $this->isTranslatableAttribute($attribute)) {
            throw new AttributeNotTranslatableException(static::class, $attribute);
        }

        if (TranslatableAttributes::variesByLocaleAlone(static::class, $attribute)) {
            return $attribute;
        }

        return self::stateKeyAt($attribute, $this->getModelDimensions()->writeCoordinate($attribute, [Translatable::DIMENSION => $locale]));
    }

    /**
     * The state key of the attribute's value at a coordinate.
     */
    private static function stateKeyAt(string $attribute, Coordinate $coordinate): string
    {
        $context = $coordinate->without(Translatable::DIMENSION);

        return $context->isEmpty() ? $attribute : $attribute.'@'.$context->key();
    }

    /*
     | content-dimensions extension hooks
     */

    /**
     * Unsaved drafts and sources: save() writes them even when no value
     * changed, and the lock refuses to start while there are any.
     *
     * @internal
     */
    public function hasPendingDimensionalExtensionWrites(): bool
    {
        return $this->translationStateChanges !== [];
    }

    /**
     * @return array<string, array<string, array<string, mixed>>>
     *
     * @internal
     */
    public function dimensionalExtensionSnapshot(): array
    {
        return $this->translationStateChanges;
    }

    /**
     * After a failed save or lock: what was pending is pending again, and
     * the states, which writes change in place, are loaded again.
     *
     * @internal
     */
    public function restoreDimensionalExtensions(mixed $snapshot): void
    {
        $this->translationStateChanges = is_array($snapshot) ? $snapshot : [];
        $this->unsetRelation('translationStates');
    }

    /**
     * @param  array<string, array<string, mixed>>  $changes  Coordinate key => attribute => value.
     *
     * @internal
     */
    public function dimensionalValuesWrittenExtension(array $changes): void
    {
        $byLocale = [];

        foreach ($changes as $key => $attributes) {
            $coordinate = Coordinate::fromKey((string) $key);

            if (! $coordinate->has(Translatable::DIMENSION)) {
                continue;
            }

            foreach (array_keys($attributes) as $attribute) {
                $byLocale[$coordinate->get(Translatable::DIMENSION)][] = self::stateKeyAt((string) $attribute, $coordinate);
            }
        }

        $this->syncTranslationStates($byLocale);
    }

    /**
     * @internal
     */
    public function writeDimensionalExtensions(): void
    {
        $this->writeTranslationStateChanges();
    }

    /**
     * Drafts and sources are read, decided and written too.
     *
     * @internal
     */
    public function reloadDimensionalExtensionsForUpdate(): void
    {
        $this->setRelation('translationStates', $this->translationStates()->lockForUpdate()->get());
    }

    /**
     * @return list<string>
     *
     * @internal
     */
    public function dimensionalExtensionRowRelations(): array
    {
        return ['translationStates'];
    }

    /**
     * Inside save()'s transaction, after the model row and translations:
     * merge the pending draft and source changes into the locked state
     * rows. Other attributes' values written meanwhile are kept.
     */
    private function writeTranslationStateChanges(): void
    {
        if ($this->translationStateChanges === []) {
            return;
        }

        $this->lockDimensionalOwnerOrFail();

        foreach ($this->translationLocales()->sort($this->translationStateChanges) as $locale => $kinds) {
            $state = $this->translationStates()->where('locale_code', (string) $locale)->lockForUpdate()->first()
                ?? $this->translationStates()->make(['locale_code' => (string) $locale]);

            foreach ($kinds as $kind => $values) {
                $merged = array_filter(
                    array_replace($state->getAttribute($kind) ?? [], $values),
                    fn (mixed $value): bool => $value !== null,
                );

                $state->setAttribute($kind, $merged === [] ? null : $merged);
            }

            if ($state->exists || $state->getAttribute('drafts') !== null || $state->getAttribute('sources') !== null) {
                $this->ensureDimensionalConnection($state);
                $state->save();
            }
        }

        $this->translationStateChanges = [];
        $this->unsetRelation('translationStates');
    }

    /**
     * The translations a save wrote: locale => their state keys.
     *
     * @param  array<string, list<string>>  $changes
     */
    private function syncTranslationStates(array $changes): void
    {
        $translated = $this->localesWithTranslations();

        foreach ($changes as $locale => $attributes) {
            $locale = (string) $locale;

            // A changed translation without a new source has none: written
            // with the state changes, later in the same save.
            $sources = $this->loadedTranslationStates()->firstWhere('locale_code', $locale)?->sources ?? [];

            foreach ($attributes as $key) {
                if (isset($sources[$key]) && ! array_key_exists($key, $this->translationStateChanges[$locale]['sources'] ?? [])) {
                    $this->translationStateChanges[$locale]['sources'][$key] = null;
                }
            }

            if (in_array($locale, $translated, true)) {
                $this->markTranslationCurrent($locale);

                continue;
            }

            $state = $this->loadedTranslationStates()->firstWhere('locale_code', $locale);

            // A locale with drafts keeps them, without the outdated flag.
            // Drafts removed by this same save don't count.
            $drafts = array_filter(
                array_replace($state->drafts ?? [], $this->translationStateChanges[$locale]['drafts'] ?? []),
                fn (mixed $draft): bool => $draft !== null,
            );

            if ($state !== null && $drafts !== []) {
                if ($state->outdated_at !== null) {
                    $state->outdated_at = null;
                    $state->save();
                }

                continue;
            }

            if ($state !== null) {
                $state->delete();
                $this->setRelation(
                    'translationStates',
                    $this->getRelation('translationStates')->reject(fn (TranslationState $candidate): bool => $candidate === $state)->values(),
                );
            }
        }
    }

    /**
     * The locales that have a value, in any context, in display order.
     *
     * @return list<string>
     */
    private function localesWithTranslations(): array
    {
        $locales = [];

        foreach (array_keys($this->getDimensionalValues()) as $key) {
            $coordinate = Coordinate::fromKey((string) $key);

            if ($coordinate->has(Translatable::DIMENSION)) {
                $locales[$coordinate->get(Translatable::DIMENSION)] = true;
            }
        }

        return array_keys($this->translationLocales()->sort($locales));
    }

    /**
     * Save a state. A new state that another process created meanwhile is
     * updated instead.
     */
    private function saveTranslationState(TranslationState $state): TranslationState
    {
        $this->ensureDimensionalConnection($state);

        if ($state->exists) {
            $state->save();

            return $state;
        }

        try {
            // A transaction (a savepoint inside one), so a failed insert
            // leaves a surrounding transaction usable, and the model's row
            // stays locked until the state is in.
            $state->getConnection()->transaction(function () use ($state): void {
                $this->lockDimensionalOwnerOrFail();
                $state->save();
            });

            return $state;
        } catch (UniqueConstraintViolationException) {
            $existing = $this->translationStates()->where('locale_code', $state->locale_code)->firstOrFail();
            $existing->forceFill(Arr::only($state->getAttributes(), ['status', 'outdated_at']))->save();
            $this->unsetRelation('translationStates');

            return $existing;
        }
    }

    /**
     * The states, loaded explicitly for writes: saving must not trip
     * Model::preventLazyLoading().
     *
     * @return Collection<int, TranslationState>
     */
    private function loadedTranslationStates(): Collection
    {
        if (! $this->relationLoaded('translationStates')) {
            $this->setRelation('translationStates', $this->translationStates()->get());
        }

        return $this->getRelation('translationStates');
    }

    /**
     * The existing state, or a new unsaved one added to the loaded
     * relation.
     */
    private function translationStateFor(string $locale): TranslationState
    {
        $states = $this->loadedTranslationStates();

        $state = $states->firstWhere('locale_code', $locale);

        if ($state === null) {
            /** @var TranslationState $state */
            $state = $this->translationStates()->make(['locale_code' => $locale]);
            $states->push($state);
        }

        return $state;
    }
}

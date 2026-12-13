# Design: Translations on Content Dimensions

Status: **approved** (2026-12-11), every proposal as written. Target: Translations 0.5.0.

## Goal

Translations becomes the locale dimension of
[`laravel-tipi/content-dimensions`](https://github.com/laravel-tipi/content-dimensions),
plus what only translations need: the translation vocabulary
(`getTranslation()`, `whereTranslation()`), Localization integration and
editorial states (outdated, status, drafts, sources).

Storage, fallback resolution, dirty tracking, the save lifecycle, locking,
queries, the column guard and serialization are deleted from Translations and
served by content-dimensions, which already implements each of them (it was
built from Translations' design).

What users gain: translated attributes that also vary by market
(`bottle_name` by locale and market), dimensional relations by locale,
resolved variants, and the write helpers (`copyDimensionalValues()`,
`inheritDimensionalValues()`, `getDimensionalChanges()`).

What stays the same for users: the model declaration, the method names,
exact reads and queries by default, the fallback policy, display order,
states. filament-translations uses only this vocabulary (checked: 25 methods,
all kept), so it should need a dependency bump and no code changes.

## The rule

**Translation methods address the locale; every other dimension comes from
the current context**, exactly like `$wine->at(locale: 'ka')`. For
attributes that vary by locale alone, which is every model today, that's
today's behaviour. For `bottle_name` (locale and market),
`getTranslation('bottle_name', 'ka')` reads `locale:ka|market:<current>`.

## Declaring a model

```php
#[Translatable(['name', 'description', 'bottle_name'])]   // extends Dimensional('locale', …)
#[Dimensional('market', ['bottle_name'])]                  // optional: content-dimensions
class Wine extends Model implements TranslatableModel      // TranslatableModel extends DimensionalModel
{
    use HasTableTranslations;                              // or HasJsonTranslations, HasSharedTableTranslations
    use HasTranslationStates;                              // optional, as today
}
```

- `#[Translatable]` extends `#[Dimensional]` with the dimension fixed to
  `locale`. Content-dimensions already reads subclasses.
- The three storage traits are kept, by name, as thin compositions:
  `HasTableTranslations` = `HasTableDimensions` + `HasTranslations`, and so on.
- Table storage keeps the `WineTranslation` row model name:
  `HasTableTranslations` defines `dimensionalValues()` to point at it.
  Content-dimensions allows that already.

## The locale dimension

Translations registers `LocaleDimension` with content-dimensions'
`DimensionRegistry`; applications don't list it in content-dimensions'
`dimensions` config.

| method | implementation |
|---|---|
| `key()` | `locale` |
| `current()` | `Localization::currentCode()`: follows `App::setLocale()` |
| `fallbacks($code)` | the bound `FallbackPolicy` (default `ContextFallbackPolicy`: the context's default, then the global default) |
| `validate($code)` (`ValidatesValues`) | any locale in the global registry, active or not, as today |
| `within($code, $callback)` | `App::setLocale()` around the callback, restored after |
| `allowsImplicitWrites()` | true: `$wine->name = …` writes the current locale |

`FallbackPolicy` and `ContextFallbackPolicy` stay public API, unchanged.

**Variants caveat.** `ContextFallbackPolicy` depends on the current locale
context (an admin panel's default may differ from the site's). Variants
resolve fallback when content is written, so they need a policy that doesn't
depend on the context. Translations documents this, and
`content-dimensions:status` should warn when a model with variants uses
the context policy. To decide in review: warn only, or refuse.

## API mapping

Each kept method delegates to content-dimensions with `['locale' => $code]`.
`$locale` still accepts `string|Locale|null` (null: the current locale).
Defaults stay Translations' own: **reads and queries are exact unless
`fallback: true`** (content-dimensions' queries default to fallback, so the
wrapper always passes the flag).

| Translations 0.5 (kept) | delegates to |
|---|---|
| `getTranslation($attr, $locale, $fallback = false)` | `getDimensionalValue()` |
| `getTranslationOrFail()` | `getDimensionalValueOrFail()` |
| `resolveTranslation()` → `ResolvedTranslation` | `resolveDimensionalValue()`, source coordinate → its locale |
| `hasTranslation()` | `hasDimensionalValue()` |
| `getTranslations($locale)` | values at the locale (rule above) |
| `getAllTranslations()`, `getTranslatedLocales()` | `getDimensionalValues()` regrouped by locale, in registry display order |
| `getDirtyTranslations()` | `getDirtyDimensionalValues()` regrouped |
| `setTranslation()`, `setTranslations()`, `fillTranslations()` | `setDimensionalValue()`, `fillDimensionalValues()` (all checked before any is set, as today) |
| `forgetTranslation()`, `forgetTranslations($locale)` | `forgetDimensionalValue()` for each attribute at the locale |
| `lockTranslationsForUpdate()` | `lockDimensionalValuesForUpdate()`, states reloaded too |
| `whereTranslation()`, `orWhereTranslation()` | `whereDimensional()` / `orWhereDimensional()` |
| `whereHasTranslation()`, `whereDoesntHaveTranslation()` | `whereHasDimensionalValue()` / its negation |
| `orderByTranslation()`, `pluckTranslation()` | `orderByDimensional()`, `pluckDimensional()` |
| `withTranslations()` | `withDimensionalValues()` |
| `getTranslatableAttributes()`, `isTranslatableAttribute()` | attributes declared for `locale` |
| `Rules\Translations` (locale → attribute → value) | checks locales and attributes as today, then the values' shape via `DimensionalValues` |

New, thin and optional: `copyTranslations(from: 'de', to: 'de-AT')` →
`copyDimensionalValues()`. Everything else of content-dimensions is
available on the model as is.

**Exceptions.** `MissingTranslationException`,
`AttributeNotTranslatableException` and `TranslationLockException` are kept
and thrown by the translation methods. *As built:* they don't extend their
content-dimensions counterparts yet, which are `final` in 0.2.0;
content-dimensions 0.2.21 makes them extendable (its 0.2.1 and 0.2.2 tags have 0.2.0's code).

## States

Behaviour unchanged: per model and locale, the `translation_states` table,
the same rules on save (a changed locale is marked current, a changed value
without a new source loses its source, a locale left without values loses
its state unless it has drafts). The table and its schemas are unchanged
and stay in Translations, with the `states` and `polymorphic` config groups.

With attributes that vary by more than the locale:

- **outdated and status** cover every value whose coordinate has that
  locale, any market. A change at `locale:ka|market:russia` marks `ka`
  current. "Left without values" means no value at any coordinate with
  `locale:ka`.
- **Drafts and sources** are per attribute and locale. For an attribute that
  also varies by market, one draft per locale is ambiguous. Proposed: in
  0.5, drafts and sources accept only attributes that vary by locale alone,
  and throw for the others. Extend later if needed. (0.6 does: they are
  keyed by attribute and the rest of the coordinate,
  "bottle_name@market:russia", in the locale's state.)

**What content-dimensions provides (0.2.0, built).** States are written in
the save's transaction, reloaded by the lock, restored after a failed save
and deleted with the model, through documented hook methods. Content-dimensions
calls them when the model has them, so traits don't collide (see "Building
on this package" in its README):

| hook | used by states for |
|---|---|
| `hasPendingDimensionalExtensionWrites(): bool` | a draft-only save opens the transaction; the lock refuses pending drafts |
| `dimensionalExtensionSnapshot()` / `restoreDimensionalExtensions($snapshot)` | pending drafts and sources survive a failed save |
| `dimensionalValuesWrittenExtension(array $changes)` | the sync rules above, before "created"/"updated" listeners |
| `writeDimensionalExtensions()` | drafts and sources, in the save's transaction |
| `reloadDimensionalExtensionsForUpdate()` | the lock reads states with locking reads |
| `dimensionalExtensionRowRelations()` | `translationStates` deleted with the model, left out of replicas |

The states table keeps its own polymorphic key handling (Translations'
`polymorphic.key_type`), so Translations keeps `MorphKeyType` and
`StringKeyMorphMany` for it.

## Storage formats and upgrading from 0.4

Content-dimensions stores coordinate keys (`locale:en`), not bare locale codes
(`en`). Proposed: adopt its formats and convert 0.4 data with a command.

| storage | 0.4 | 0.5 |
|---|---|---|
| JSON | `{"en": "Saperavi"}` | `{"locale:en": "Saperavi"}` |
| table | `wine_translations.locale_code` = `en` | `coordinate` = `locale:en` (the user's schema: rename the column) |
| shared | `translations` (`translatable_*`, `locale_code`) | content-dimensions' `dimensional_values` (`owner_*`, `coordinate`) |
| states | `translation_states` | unchanged |

`php artisan translations:upgrade` converts in place, per model and in
chunks: it rewrites JSON keys, prefixes table storage coordinates (after
the user's schema renames the column), and copies shared rows into
`dimensional_values`. It has `--dry-run`, and it is idempotent. The CHANGELOG
has the upgrade guide.

*Rejected:* a compatibility mode in content-dimensions (bare keys and
configurable column names for one-dimension models). It would avoid
converting data, but content-dimensions would carry a second format for
good, and adding a market to a translated attribute would need the
conversion anyway.

## Removed from Translations

- The storage internals: `HasTranslations`' lifecycle, `JsonTranslationSql`,
  `TranslatableColumnGuard` (now `DimensionalColumnGuard`),
  `TranslatableColumnQueryException`, `MalformedTranslationsException`.
  About 2,000 of the 3,700 source lines.
- Shared storage's own table: the `Translation` model, its schemas and the
  `shared` config group. Shared storage is configured in content-dimensions
  (`tipi.content-dimensions.shared`).
- `translations:prune-orphans` keeps pruning states. Orphaned shared values
  belong to content-dimensions, which needs its own
  `content-dimensions:prune-orphans` (it has none yet).

## Plan

1. **content-dimensions 0.2.0** (done, on its `0.2` branch): the
   extension hooks, `prune-orphans`, and `Contracts\ContextualFallbacks`
   with the status warning.
2. **Translations core** (done): `LocaleDimension`, the storage traits,
   delegation. The existing test suite is the specification: it is kept,
   with changes only where storage formats show (fixtures, raw assertions).
3. **States** on the hooks (done with step 2: the old save lifecycle they
   hooked into was removed).
4. **`translations:upgrade`**, the upgrade guide, README (done).
5. **filament-translations:** bump to `^0.5`, run its suite.

All on branches. Each package's suite and PHPStan must pass on SQLite,
MySQL 8.4 and PostgreSQL 15 and 18.

## As built: differences from the proposal

- Exceptions don't extend content-dimensions' (see API mapping).
- Table and shared storage's row relation is content-dimensions'
  `dimensionalValues()`, not `translations()`: `with('translations')`
  becomes `with('dimensionalValues')`, a custom relation is defined as
  `dimensionalValues()`, and serialized rows (made visible) are under
  `dimensional_values`. `withTranslations()` still loads every row.
- Locale codes must match content-dimensions' coordinate values
  (letters, digits, `.`, `_`, `-`): codes with other characters throw
  `InvalidCoordinateException`. Localization's configured codes always do.
- Querying a translatable attribute as a column throws content-dimensions'
  `DimensionalColumnQueryException`, whose message names
  `whereDimensional()`.
- Malformed stored JSON throws `MalformedDimensionalValuesException`.
- Unsupported operators throw content-dimensions' message ("Unsupported
  dimensional query operator").
- `tipi.translations.shared` is refused with a message pointing at
  `tipi.content-dimensions.shared`.
- `LocaleDimension::within()` sets the application locale, which
  Localization reads only for active locales: within an inactive locale,
  the current locale is the context's default. `at(locale: …)` and the
  translation methods read inactive locales as before.

## Decisions

1. `translations:upgrade` is built, tested against 0.4 tables.
2. content-dimensions 0.2.0 gets the hooks and `prune-orphans`.
3. Version 0.5.0.
4. Drafts and sources accept only attributes that vary by locale alone
   (0.5; 0.6 keeps them per context).
5. Variants with a context-dependent fallback policy: `content-dimensions:status`
   warns, through an optional `Contracts\ContextualFallbacks` on dimensions
   (content-dimensions knows nothing of Localization's contexts).

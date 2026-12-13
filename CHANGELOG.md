# Changelog

All notable changes to this package are documented here. The package follows semantic versioning; before 1.0, minor versions may break the API.

## 0.6.1 (unreleased)

### Added
- The locale dimension implements content-dimensions' `ListsValues`: `Dimensions::values('locale')` lists every locale of Localization's registry, active or not, in display order, with its name.

### Changed
- Requires `laravel-tipi/content-dimensions` ^0.3.0.

## 0.6.0 (unreleased)

### Added
- **Drafts and sources for attributes that vary by other dimensions too** (a bottle name by locale and market). Like translations, the draft and source methods take the locale and read the other dimensions from the current context: in the Russian market, `setTranslationDraft('bottle_name', 'ka', …)` keeps a draft of `locale:ka|market:russia`. Publishing, changing or removing a value in one market clears that market's draft or source only. States stay one per locale: a draft in any market keeps its locale's state.

### Changed
- Requires `laravel-tipi/content-dimensions` ^0.2.21, whose exceptions are no longer `final` (its 0.2.1 and 0.2.2 tags have 0.2.0's code).
- `MissingTranslationException`, `AttributeNotTranslatableException` and `TranslationLockException` extend content-dimensions' `MissingDimensionalValueException`, `AttributeNotDimensionalException` and `DimensionalLockException`, so handlers of either catch them. Their messages and properties are unchanged; they gain the parent's (`coordinate`, `class`).
- `getDirtyTranslationStates()` keys the changes of such attributes as they are stored (`bottle_name@market:russia`).

### Removed
- `InvalidTranslatableModelException::stateOfMultiDimensionalAttribute()`: nothing throws it any more.

### Upgrading from 0.5
Nothing to do: drafts and sources stored by 0.5 keep their keys (attribute names), and the database tables are unchanged.

## 0.5.0

Translations is built on [laravel-tipi/content-dimensions](https://github.com/laravel-tipi/content-dimensions): translatable attributes are the attributes that vary by its `locale` dimension, and content-dimensions stores, reads, queries and saves them. The translation API is unchanged, but the storage formats change: see "Upgrading from 0.4" below, and `php artisan translations:upgrade`.

### Added
- Requires `laravel-tipi/content-dimensions` ^0.2. The package registers the `locale` dimension (`LocaleDimension`): Localization's current locale, any locale of its registry, the bound `FallbackPolicy`.
- Translatable models are content-dimensions models (`TranslatableModel` extends `DimensionalModel`, `#[Translatable]` extends `#[Dimensional]`), so all of content-dimensions works on them: `at(locale: 'ka')`, `whereDimensional()`, write helpers, `getDimensionalChanges()`, dimensional relations, resolved variants.
- **Other dimensions:** a translatable attribute may vary by a market or channel too (`#[Translatable(['bottle_name'])]` with `#[Dimensional('market', ['bottle_name'])]`). Translation methods address the locale; the other dimensions come from the current context. States cover every value of a locale; drafts and sources take only attributes that vary by the locale alone.
- `copyTranslations(from: 'de', to: 'de-AT')`: start a locale from another, in every context.
- `php artisan translations:upgrade` converts what 0.4 stored, in place (`--model`, `--dry-run`, `--shared-table`, `--chunk`).
- `ContextFallbackPolicy` implements content-dimensions' `ContextualFallbacks`, so `content-dimensions:status` warns about models with resolved variants that use it.

### Changed
- **Storage formats** are content-dimensions': JSON columns are keyed by coordinate (`{"locale:en": "Saperavi"}`), table storage's `locale_code` column is a `coordinate` column (`locale:en`), and shared storage uses content-dimensions' `dimensional_values` table (`owner_type`, `owner_id`, `coordinate`) instead of `translations`.
- Table and shared storage's rows are the `dimensionalValues()` relation instead of `translations()`. A custom table storage relation is defined as `dimensionalValues()`. `withTranslations()` still eager loads every row; content-dimensions' `withDimensionalValues()` loads only what reads at the current context need.
- Shared storage is configured in content-dimensions (`tipi.content-dimensions.shared`: `register_schema`, `model`, and its own `polymorphic.key_type`). A `tipi.translations.shared` group is refused with a pointer there. `tipi.translations.polymorphic.key_type` now applies to the states table only.
- `translations:prune-orphans` prunes translation states only; `content-dimensions:prune-orphans` prunes shared values.
- Querying a translatable attribute as a column throws content-dimensions' `DimensionalColumnQueryException`, malformed stored JSON its `MalformedDimensionalValuesException`, and a mismatched shared-table key or connection its `InvalidDimensionalModelException`.
- Locale codes must fit content-dimensions' coordinate values (letters, digits, `.`, `_`, `-`); others throw `InvalidCoordinateException`.
- Declaration errors (no or an invalid `#[Translatable]`) throw content-dimensions' `InvalidDimensionalModelException`.

### Removed
- `Models\Translation`, `Config\SharedTableConfig`, `Schemas\TranslationColumns` and the `*KeyTranslationSchema` classes, `MorphKeyType::translationSchema()`: shared storage's table, model and schemas are content-dimensions'.
- `Support\TranslatableColumnGuard` (content-dimensions' `DimensionalColumnGuard`), `Support\JsonTranslationSql`, `Exceptions\TranslatableColumnQueryException`, `Exceptions\MalformedTranslationsException`.
- `InvalidTranslatableModelException::missingDeclaration()` and `invalidDeclaration()`.

### Upgrading from 0.4
Back up the database first. Then, before deploying code that reads translations:

1. `composer require laravel-tipi/translations:^0.5`, which installs content-dimensions.
2. **Configuration.** Remove the `shared` group from `config/tipi/translations.php`. If you use shared storage, publish content-dimensions' configuration (`php artisan vendor:publish --tag=content-dimensions-config`), set `shared.register_schema` to `true` and `polymorphic.key_type` to the key type you used. A custom shared model extends `Tipi\ContentDimensions\Models\DimensionalValue` (with `owner_*` columns) and is configured as `tipi.content-dimensions.shared.model`. Don't list a `locale` dimension in content-dimensions' `dimensions`: Translations registers it.
3. **Code.** Rename relations named `translations` to `dimensionalValues`: a custom table storage relation (`translations(): HasMany` becomes `dimensionalValues(): HasMany`), `with('translations')`, `has('translations')`, `makeVisible('translations')`. Catch the content-dimensions exceptions listed above where you caught the removed ones.
4. **Schema.**
   - Table storage: in each translation table's schema, rename `locale_code` to `coordinate`, with a length of 255, and the unique index to the foreign key and `coordinate`. Generate with the rename as the intention, so the values are kept: `php artisan schema:generate --resolve=wine_translations.locale_code=rename:coordinate --resolve=wine_translations.coordinate=modify` (one pair per table).
   - Shared storage: the old `translations` table is no longer declared. Keep it for step 5 by no longer managing it: `php artisan schema:snapshot translations --forget` (use your table name). `schema:generate` then creates `dimensional_values` and leaves `translations` alone.
   - Run `php artisan migrate`.
5. **Data.** `php artisan translations:upgrade --model="App\Models\Wine" --model="App\Models\Grape" --dry-run` reports what would change; run it without `--dry-run` to convert. Name every model with JSON or table storage; shared storage's rows are copied from the `translations` table (`--shared-table` for another name) without naming models. Running it again changes nothing, so it can be repeated after a failure.
6. Check the translations, then drop the old `translations` table with a migration of your own.

Translation states are unchanged: their table, columns and rows stay as they are.

## 0.4.0

The package tables are declared with [laravel-tipi/db-schema](https://github.com/laravel-tipi/db-schema) 0.2 instead of published migrations, the configuration moves to `config/tipi/translations.php` with nested, validated groups, and the package requires Localization 0.3. All three are breaking changes; see "Upgrading from 0.3" below.

### Added
- Schema classes for the package tables, registered with DB Schema only when its registry is resolved (the `schema:*` commands), never during requests: `Schemas\TranslationColumns` and `Schemas\TranslationStateColumns` (abstract, for applications that declare the tables themselves), the `Schemas\MorphKeys\*MorphKey` traits for the `translatable_id` column, and one concrete schema per table and key type (`IntegerKeyTranslationSchema`, `UuidKeyTranslationStateSchema`, ...). Each table is declared once enabled (`shared.register_schema`, `states.register_schema`, both `false` by default, so an application using JSON or table storage gets no table it doesn't use). Applications create the tables with `php artisan schema:generate` and `php artisan migrate`, and `schema:status` reports drift.
- Configuration objects (`Config\TranslationsConfig` with `SharedTableConfig`, `StatesConfig` and `PolymorphicConfig`), bound in the container as the instances the root object owns, validated when first used.
- `InvalidTranslationsConfigurationException` (an `InvalidArgumentException`) for configuration errors, naming the offending key.
- `TranslationLockException`: `lockTranslationsForUpdate()` refuses, before reading and before calling the callback, when a surrounding SQLite transaction reads a snapshot another connection has changed since.
- A "Public API" section in the README; implementation classes and the protected hooks the traits add to models are marked `@internal`.
- PostgreSQL 15 and 18, and SQLite 3.37, in CI. The concurrency tests run on SQLite too (a WAL database file, in Laravel's default `DEFERRED` mode and in `IMMEDIATE` mode), so no test is skipped on any engine.

### Changed
- Configuration file `config/tipi/translations.php`, key `tipi.translations`, in three groups: `shared` (`register_schema`, `model`), `states` (`register_schema`, `model`, `status_enum`) and `polymorphic` (`key_type`, formerly `morph_key_type`). Groups are merged key by key with the package defaults, so a published file may override single options, also with `config:cache`.
- The configuration rejects unknown keys and values of the wrong type instead of casting or ignoring them.
- The package tables are the configured models' tables, on their connections: `Translation` and `TranslationState` declare `$table` (`translations`, `translation_states`); extend them to use another table or connection. The table options are gone.
- The unique keys are named `tipi_translations_owner_unique` and `tipi_translation_states_owner_unique` on every engine and for any table name (they were `{table}_owner_unique`).
- Requires `laravel-tipi/localization` ^0.3 and `laravel-tipi/db-schema` ^0.2. Translations uses only Localization's public API (the current locale, the registry, the current context) and is tested with every combination of its storage drivers.
- A save of a model with translation states locks the model's row once, not again for every new state.
- On SQLite, which has no row locks, locking a model's row takes the database's write lock first (a write that matches no row), and JSON storage does so before its merge read. `lockTranslationsForUpdate()` therefore hands its callback what is stored now in `DEFERRED` transactions (Laravel's default) too; before, a surrounding transaction that had read could pass it a stale value, and only the write failed.
- `TranslationState::statusEnum()` reads the configuration object.

### Removed
- The published migrations (`create_translations_table`, `create_translation_states_table`) and the `translations-migrations` publish tag.
- `Translation::modelClass()`: resolve `Config\SharedTableConfig` and read `$model`.
- `MorphKeyType::configured()` and `MorphKeyType::addColumns()`: resolve `Config\PolymorphicConfig` and call `resolvedKeyType()`; the columns are declared by the schemas.
- `InvalidTranslatableModelException::invalidConfiguration()`: configuration errors throw `InvalidTranslationsConfigurationException`, when the configuration is first used instead of when a model reads it.
- MariaDB support (DB Schema and Localization 0.3 support MySQL 8.4, PostgreSQL 15+ and SQLite 3.37+).

### Upgrading from 0.3
1. Publish the new configuration (`php artisan vendor:publish --tag=translations-config`), move your settings into its groups (`morph_key_type` becomes `polymorphic.key_type`) and delete `config/translations.php`. If you use shared storage or translation states, set `shared.register_schema` or `states.register_schema` to `true`: both tables are opt-in now. Upgrade Localization's configuration as its 0.3 changelog describes.
2. Custom table names: replace `shared.table` and `states.table` with models that extend `Translation` and `TranslationState` and set `$table`, and configure them as `shared.model` and `states.model`.
3. Existing tables: adopt them instead of running the old migrations, then generate the difference. Verified on MySQL 8.4, PostgreSQL 15 and 18 and SQLite:
   - PostgreSQL only: the 0.3 migrations created `id` as `BIGSERIAL`, the schemas declare an identity column, and DB Schema does not convert SERIAL columns. Convert them first, for each table, keeping the ids:
     ```sql
     ALTER TABLE "translations" ALTER COLUMN "id" DROP DEFAULT;
     DROP SEQUENCE "translations_id_seq";
     ALTER TABLE "translations" ALTER COLUMN "id" ADD GENERATED BY DEFAULT AS IDENTITY;
     SELECT setval(pg_get_serial_sequence('"translations"', 'id'), coalesce(max("id"), 0) + 1, false) FROM "translations";
     ```
   - `php artisan schema:snapshot translations translation_states --from=database` records the live tables (use your table names).
   - `php artisan schema:generate` shows the changes: the unique keys are renamed (`{table}_owner_unique` becomes `tipi_translations_owner_unique` and `tipi_translation_states_owner_unique`). No decision or approval is needed.
   - `php artisan migrate`, then `php artisan schema:status` reports both tables as up to date. Rows are kept.
   - If you use neither shared storage nor states, leave both `register_schema` options `false`, and drop the tables yourself if you created them.
4. On SQLite with concurrent writers, `'transaction_mode' => 'IMMEDIATE'` is recommended: `DEFERRED` transactions that read before `lockTranslationsForUpdate()` can be refused with `TranslationLockException` (see the README's "Read-modify-write").

## 0.3.0

Drafts and locked updates, for editors such as `laravel-tipi/filament-translations`. The translation states table gains columns, with no upgrade path from 0.2: install the migrations anew.

- Translation drafts (`setTranslationDraft($attribute, $locale, $value, $source)`, `getTranslationDraft()`, `getTranslationDrafts()`, `forgetTranslationDraft()`) and source fingerprints (`setTranslationSource()`, `getTranslationSource()`) on `HasTranslationStates`: unpublished values beside the published ones, never read as translations, written in the save's transaction and merged per attribute. A draft carries its own source (`getTranslationDraftSource()`); a translation changed without a new source forgets its old one. The states table has `drafts` and `sources` JSON columns.
- `lockTranslationsForUpdate($callback)`: read, decide and write in one locked transaction, with locking reads in every storage, for optimistic concurrency and merges without lost updates. Tested with concurrent processes, including inside transactions that read before.
- Requires `illuminate/console` and `illuminate/contracts`, which it uses directly.

## 0.2.0

A rewrite around a small model API and Localization 0.2. It shares no API, configuration or schema with 0.1 and has no upgrade path from it: install it as a new package.

- Requires PHP 8.5, Laravel 13 and `laravel-tipi/localization` ^0.2. Locales, the current locale and contexts come from Localization.
- `#[Translatable([...])]` attribute to declare translatable attributes. It is inherited by subclasses.
- Three storages behind one API: JSON columns (`HasJsonTranslations`), a dedicated table per model (`HasTableTranslations`) and a shared polymorphic table (`HasSharedTableTranslations`, one row per model, locale and attribute with a JSON `value`).
- A single `TranslatableModel` contract for every storage: `getTranslation()`, `getTranslationOrFail()`, `resolveTranslation()`, `hasTranslation()`, `getTranslations()`, `getAllTranslations()`, `getTranslatedLocales()`, `setTranslation()`, `setTranslations()`, `fillTranslations()`, `forgetTranslation()`, `forgetTranslations()`, `getDirtyTranslations()`, `getTranslatableAttributes()`, `isTranslatableAttribute()`.
- Attribute access (`$model->name`) falls back: requested locale → current context default → global default. Explicit reads are exact by default, with `fallback: true` to opt in.
- `ResolvedTranslation` reports whether a value is translated, a fallback or missing, and which locale it came from.
- `MissingTranslationException` for required translations, a domain exception rather than an HTTP one.
- `FallbackPolicy` contract with the default `ContextFallbackPolicy`.
- `null` always means "missing" and is never stored. Empty strings, `0` and `false` are values and never fall back.
- Writes through Eloquent: attribute assignment, `create()`, `update()` and `fill()` write the current locale. Translations are written inside Eloquent's save lifecycle, in one transaction with the model row, so `saveQuietly()`, `saveOrFail()`, `saveOrIgnore()`, `push()`, `touch()`, factories and models with their own `save()` store them too.
- A defined listener contract: changes made in `saving`, `creating` and `updating` listeners are part of the save; `created`, `updated` and `saved` listeners see translations stored and report them dirty and changed like columns; changes those listeners make stay pending for the next save.
- A failed save (listener, write or commit) leaves every translation change pending, restores the loaded storage state and leaves a new model new, so `save()` can be retried.
- The package never retries a save or delete itself; retrying is the application's choice, documented with its effect on events.
- Concurrency safety, tested with concurrent processes on MySQL, MariaDB and PostgreSQL: JSON storage merges changed values into a locked fresh read; table storage writes each locale with one atomic upsert and deletes an emptied row only if it is still empty; shared storage writes each value as its own row with one upsert.
- Every storage locks the model's row before writing translation rows, and `delete()` locks it before deleting them: a model deleted by another process can't receive rows, and saving its translations throws `ModelNotFoundException`.
- `delete()` removes the model and its translation rows (table, shared, states) in one transaction, after `deleting` listeners allowed it, and also with events disabled (`deleteQuietly()`, `forceDeleteQuietly()`).
- `translations:prune-orphans` deletes shared translations and translation states left behind by deletes that bypass Eloquent (`--pretend` counts them).
- `translations.morph_key_type`: `int`, `uuid`, `ulid` or `string` keys for the polymorphic tables (shared translations and states). `string` supports models with mixed key types in one table, on every database. `null` follows Laravel's default morph key type. Models whose keys don't fit throw `InvalidTranslatableModelException` before any query.
- The model and its translation rows must share a connection; a translation model on another connection throws `InvalidTranslatableModelException` instead of writing outside the model's transaction.
- Table and shared storage expose a `translations()` relation, hidden from `toArray()`. Rows are written with upserts: casts and mutators apply, the translation model's events don't fire.
- JSON storage reads and writes its columns itself (no `array` cast), stores unescaped UTF-8 ordered by locale display order, and stores `NULL` instead of an empty object.
- Serialization returns resolved values in every storage.
- Query scopes `whereTranslation()`, `orderByTranslation()`, `pluckTranslation()`, `whereHasTranslation()`, `whereDoesntHaveTranslation()` and `withTranslations()`. Every translation scope accepts `fallback:`. `ilike` and `not ilike` are PostgreSQL only and throw `InvalidArgumentException` on other databases. `orderByTranslation()` sorts missing values last on every database.
- JSON- and shared-storage queries compare by the stored JSON type: numbers numerically (with numeric operands) and other values as text in the connection's collation, so the storages compare and sort the same way on every database. Unsupported operands (booleans, arrays, `like` with a number) throw `InvalidArgumentException`.
- `pluckTranslation()` returns values typed like model reads: cast by the translation model, or decoded JSON.
- `TranslatableColumnQueryException`: `where()`, `orderBy()` and `firstOrCreate()` lookups on a translatable attribute throw instead of matching nothing or creating duplicates.
- `Rules\Translations` validation rule for translation payloads, optionally limited to a locale context.
- `HasTranslationStates` trait with `getTranslationState()`, `isTranslationOutdated()`, `markTranslationOutdated()`, `markTranslationCurrent()`, `markOtherTranslationsOutdated()` and `setTranslationStatus()`. States are kept in sync on `save()` and don't trip `Model::preventLazyLoading()`.
- `isDirty()`, `isClean()` and `wasChanged()` understand translated attributes, with and without timestamps, and survive PHP serialization. A translation-only save is a normal Eloquent update in every storage: update events fire once, `updated_at` changes and `$touches` owners are touched. `discardChanges()` and `refresh()` discard unsaved translations.
- `replicate()` copies translations in every storage.
- Two migrations, `create_translations_table` and `create_translation_states_table`, configured by `translations.shared.*`, `translations.states.*` and `translations.morph_key_type`.
- Exceptions implement the `TranslationException` interface. Locale errors use Localization's exceptions.
- The test suite runs on SQLite, MySQL, MariaDB and PostgreSQL (`composer check:all` with the bundled `compose.yaml`), including query-count tests and multi-process concurrency tests, plus an opt-in storage benchmark (`vendor/bin/pest tests/Benchmarks`).

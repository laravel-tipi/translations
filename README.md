# Laravel Tipi Translations

Translatable Eloquent attributes for Laravel 13, built on [`laravel-tipi/localization`](https://github.com/laravel-tipi/localization) and [`laravel-tipi/content-dimensions`](https://github.com/laravel-tipi/content-dimensions): translations are the locale dimension of content-dimensions, with the translation vocabulary, Localization's locales and contexts, and editorial states on top.

```php
#[Translatable(['name', 'description'])]
class Wine extends Model implements TranslatableModel
{
    use HasTableTranslations; // or HasJsonTranslations, or HasSharedTableTranslations
}

$wine->name;                                   // "საფერავი", or the fallback when Georgian is missing
$wine->getTranslation('name', 'ka');           // exactly what is stored for Georgian, or null
$wine->setTranslation('name', 'ka', 'საფერავი')->save();
Wine::whereTranslation('name', 'like', '%sap%')->orderByTranslation('name')->get();
```

- **Three storages, one API**: JSON columns on the model's table, a dedicated translation table per model, or one shared polymorphic table for every model (content-dimensions' storages).
- **More than the locale**: an attribute may vary by a market or channel too ([Other dimensions](#other-dimensions)), and everything of content-dimensions works on translatable models.
- **Predictable reads**: attribute access falls back; explicit methods return exactly what is stored.
- **Context-aware fallback** using Localization's locale contexts.
- **Atomic, concurrency-safe writes** inside Eloquent's own save lifecycle, with model events and change tracking that behave like columns.
- **Queries** that filter, order and pluck by translated values on MySQL, PostgreSQL and SQLite.
- **Declarative tables**: the package's tables are [DB Schema](https://github.com/laravel-tipi/db-schema) declarations; your application generates and owns the migrations.
- **No N+1**: eager load once, read any locale with or without fallback for free.

## Contents

- [Installation](#installation)
- [Database tables](#database-tables): schemas, custom models, tables and connections
- [Making a model translatable](#making-a-model-translatable): JSON, table and shared storage
- [Reading translations](#reading-translations) — implicit vs. explicit access
- [Missing translations](#missing-translations)
- [Fallback](#fallback)
- [Writing translations](#writing-translations)
- [Deleting models](#deleting-models)
- [Querying](#querying)
- [Eager loading and performance](#eager-loading-and-performance)
- [Serialization and APIs](#serialization-and-apis)
- [Validation](#validation)
- [Choosing a storage](#choosing-a-storage)
- [Translation states](#translation-states)
- [Other dimensions](#other-dimensions)
- [Upgrading from 0.4](#upgrading-from-04)
- [Common mistakes and edge cases](#common-mistakes-and-edge-cases)
- [Configuration](#configuration)

## Requirements

- PHP 8.5+, Laravel 13
- `laravel-tipi/localization` ^0.3, configured with your locales
- `laravel-tipi/content-dimensions` ^0.2 (installed with the package), which stores and queries the translations
- `laravel-tipi/db-schema` ^0.2 (installed with the package) for the package's tables
- MySQL 8.4, PostgreSQL 15 or later, or SQLite 3.37 or later. The suite runs on each of them, at the minimum versions and on PostgreSQL 18. Querying JSON and shared storage on another database throws a `LogicException` instead of guessing.

## Installation

```bash
composer require laravel-tipi/translations
```

That is all for JSON and table storage, which use your own columns and tables: with the default configuration the package declares no table and opens no connection of its own. The package registers the `locale` dimension with content-dimensions itself: don't list it in content-dimensions' `dimensions` configuration.

[Shared storage](#shared-storage) uses content-dimensions' `dimensional_values` table, and [translation states](#translation-states) the package's `translation_states` table. Each is declared with [DB Schema](https://github.com/laravel-tipi/db-schema) once you enable it. Your application generates the migration and runs it:

```bash
php artisan vendor:publish --tag=content-dimensions-config   # shared storage: shared.register_schema
php artisan vendor:publish --tag=translations-config         # states: states.register_schema
php artisan schema:generate                                   # review the plan; writes the migration
php artisan migrate
```

Both tables are polymorphic: their key column follows `polymorphic.key_type` (content-dimensions' for the shared table, this package's for states; see [Model keys and morph types](#model-keys-and-morph-types)), so set it first if your models use UUID or ULID keys.

Locales come from Localization: configure them there (`config/tipi/localization.php`). Translations does not define locales of its own.

## Database tables

The package ships no migrations. Its tables are declared by schema classes, which DB Schema registers only while a `schema:*` command runs: ordinary requests load and compile nothing of it. Your application generates, reviews and owns the migrations, and `php artisan schema:status` reports drift.

| Table | Used by | Declared by | Registered when |
|---|---|---|---|
| `dimensional_values` | `HasSharedTableTranslations` | content-dimensions (`Schemas\DimensionalValueColumns`) | `tipi.content-dimensions.shared.register_schema` is `true` (default `false`) |
| `translation_states` | `HasTranslationStates` | `Schemas\TranslationStateColumns` | `tipi.translations.states.register_schema` is `true` (default `false`) |

The shared table is content-dimensions': see its README for its columns, model and options. The rest of this section is about the states table.

- **Integrity.** One state per model and locale (unique key `tipi_translation_states_owner_unique`). Owners and locales are `NOT NULL`. The table is polymorphic, so there is no foreign key (see [Integrity without a foreign key](#integrity-without-a-foreign-key)). The key is named after the package because schema attributes can't follow a configured table name, so the table exists once per database.
- **Custom model, table and connection.** The table and connection are those of the configured model (`states.model`): extend `TranslationState`, set `$table` or `$connection`, and configure the subclass. The package reads, writes and declares that table on that connection. Translatable models must use the same connection as their states.
- **Key type.** `polymorphic.key_type` selects the variant of the schema (`IntegerKeyTranslationStateSchema`, `UuidKeyTranslationStateSchema`, and so on).
- **Upgrading** the package changes no table by itself. When a release changes a declaration, `schema:status` reports the table as changed and you generate a migration as for any change. Changing a configured model's table or connection later is not a move: DB Schema treats it as a new table and asks before dropping the old one.

To own a table (to add columns or indexes, say), leave the package's schema disabled and declare your own from the abstract columns and the key trait of your key type:

```php
namespace App\Schemas;

use Tipi\DbSchema\Attributes\Column;
use Tipi\DbSchema\Attributes\Table;
use Tipi\Translations\Schemas\MorphKeys\IntegerMorphKey;
use Tipi\Translations\Schemas\TranslationStateColumns;

#[Table('translation_states')]
class TranslationStateSchema extends TranslationStateColumns
{
    use IntegerMorphKey; // or UuidMorphKey, UlidMorphKey, StringMorphKey

    #[Column(length: 32)]
    public ?string $reviewer;
}
```

While both are registered, DB Schema refuses with an error naming both classes, never picking one.

## Making a model translatable

A translatable model has three parts: the `TranslatableModel` interface, a storage trait, and the `#[Translatable]` attribute listing the translatable attributes. `#[Translatable([...])]` is content-dimensions' `#[Dimensional('locale', [...])]`, and the storage traits are content-dimensions' storages with the translation methods added, so a translatable model is a content-dimensions `DimensionalModel` too.

### JSON storage

Each translatable attribute is a JSON column on the model's table.

```php
use Illuminate\Database\Eloquent\Model;
use Tipi\Translations\Attributes\Translatable;
use Tipi\Translations\Concerns\HasJsonTranslations;
use Tipi\Translations\Contracts\TranslatableModel;

#[Translatable(['name', 'description'])]
class Grape extends Model implements TranslatableModel
{
    use HasJsonTranslations;
}
```

```php
#[Table('grapes', model: Grape::class)]
#[Timestamps]
class GrapeSchema extends Schema
{
    #[Id]
    public int $id;

    #[Column(type: 'json')]
    public ?array $name;

    #[Column(type: 'json')]
    public ?array $description;
}
```

The examples declare tables with DB Schema; a Laravel migration with the same columns works the same way.

A column holds an object keyed by coordinate: `{"locale:en": "Saperavi", "locale:ka": "საფერავი"}`. Do not add casts for these columns.

### Table storage

Translations live in a separate table with one row per locale (per coordinate, for [attributes that vary by more](#other-dimensions)).

```php
use Tipi\Translations\Concerns\HasTableTranslations;

#[Translatable(['name', 'description'])]
class Wine extends Model implements TranslatableModel
{
    use HasTableTranslations;
}

class WineTranslation extends Model
{
    // A plain Eloquent model. Add casts here if you need them.
}
```

```php
#[Table('wine_translations', model: WineTranslation::class)]
#[Timestamps]
#[Unique(columns: ['wine_id', 'coordinate'])]
class WineTranslationSchema extends Schema
{
    #[Id]
    public int $id;

    #[ForeignId]
    #[ForeignKey(on: WineSchema::class, onDelete: 'cascade')]
    public int $wine_id;

    #[Column(length: 255)]
    public string $coordinate;

    #[Column(length: 255)]
    public ?string $name;

    #[Column(type: 'text')]
    public ?string $description;
}
```

By convention the translation model is the model's class name plus `Translation`, in the same namespace. To use another model or foreign key, define the relation yourself:

```php
public function dimensionalValues(): HasMany
{
    return $this->hasMany(WineText::class, 'wine_id');
}
```

The translation table needs the foreign key, a `coordinate` column holding the coordinate key (`locale:en`, or `locale:en|market:russia` for attributes that vary by a market too) and one **nullable** column per translatable attribute. The unique index on the foreign key and `coordinate` is required: rows are written with upserts against it, it keeps one row per locale, and every read and query uses it. A foreign key constraint with `cascadeOnDelete()` is recommended: the package deletes rows with the model, and the constraint also covers deletes that bypass Eloquent.

Rows are written with upsert queries, so the translation model's casts and mutators apply, but its model events and `$touches` don't run.

### Shared storage

Every model's translations live in one polymorphic table, one row per model, locale and attribute. No translation table or model per model, and no migration when you make another model translatable or add an attribute.

```php
use Tipi\Translations\Concerns\HasSharedTableTranslations;

#[Translatable(['name', 'description'])]
class Region extends Model implements TranslatableModel
{
    use HasSharedTableTranslations;
}
```

Enable content-dimensions' `dimensional_values` table (`tipi.content-dimensions.shared.register_schema`), then generate and run its migration (see [Installation](#installation)). The table has `owner_type`, `owner_id`, `attribute`, `coordinate`, a JSON `value` and timestamps, with a unique index on the first four. Its model and connection are configured in content-dimensions (`shared.model`).

- Values are JSON, as in JSON storage: strings, numbers, booleans and arrays keep their type, and queries compare them the same way. There are no per-attribute casts or column types.
- The rows are the `dimensionalValues` relation (`MorphMany` of `Tipi\ContentDimensions\Models\DimensionalValue`). Eager load it like table storage's.
- `owner_type` is the model's [morph class](https://laravel.com/docs/eloquent-relationships#custom-polymorphic-types): the class name, or its alias in the morph map. Use a morph map (`Relation::enforceMorphMap()`) so renaming a class doesn't strand its rows. A subclass is its own morph class unless mapped, so its rows are separate from its parent's.
- The `DimensionalValue` model is for reading across models (reports, exports, "everything missing in Georgian"). Write through the translatable models.

#### Model keys and morph types

The key column has one type per table, set before generating the migration: `polymorphic.key_type` in `config/tipi/content-dimensions.php` for the shared table's `owner_id`, and in `config/tipi/translations.php` for the states table's `translatable_id`. Set both to the same type if you use both tables.

| `polymorphic.key_type` | Column (MySQL / PostgreSQL / SQLite) | Models |
|---|---|---|
| `null` (default) | follows Laravel's default morph key type (`Schema::morphUsingUuids()` / `morphUsingUlids()`), else `int` | |
| `'int'` | `bigint unsigned` / `bigint` / `integer` | integer keys |
| `'uuid'` | `char(36)` / `uuid` / `varchar` | UUID keys (`HasUuids`) |
| `'ulid'` | `char(26)` / `char(26)` / `varchar` | ULID keys (`HasUlids`) |
| `'string'` | `varchar(64)` | **any mix** of integer, UUID, ULID and string keys |

Use `'string'` when your translatable models mix key types. Keys are then stored and compared as strings: the package's relation casts the model's key in its subqueries, so PostgreSQL's strict typing and MySQL's indexes both work, including in `has()`, `whereHas()` and `withCount()`. A model whose key type or value doesn't fit the column throws before any query (content-dimensions' `InvalidDimensionalModelException` for the shared table, `InvalidTranslatableModelException` for states), because databases would otherwise reject it, find nothing or store a wrong value depending on the engine.

The key type must match the columns: change it only together with them. `schema:generate` then plans the column change like any other.

#### Integrity without a foreign key

A polymorphic table can't have a foreign key. The package makes up for it where it can:

- Deleting a model deletes its rows (and translation states) in the same transaction, also with events disabled (`deleteQuietly()`). Soft deletes keep them; `forceDelete()` removes them.
- Writing translations locks the model's row first. A model deleted by another process while you edit it can't get rows: `save()` throws `ModelNotFoundException`, as a foreign key would fail the insert, and your changes stay pending.

Rows are still left behind when a model is deleted **without Eloquent**: `Region::query()->delete()`, raw SQL, `DB::table(...)`, or a database cascade from another table. Remove them with:

```bash
php artisan content-dimensions:prune-orphans --pretend   # shared values: count them
php artisan content-dimensions:prune-orphans             # delete them
php artisan translations:prune-orphans                   # translation states (--pretend too)
```

Each checks every type in its table against its model's table, and skips (and reports) types without a model class, so it never deletes data it can't verify. Schedule them if your application deletes models in bulk.

`#[Translatable]` is inherited: a subclass of `Wine` is translatable without repeating it.

## Reading translations

**This is the most important rule of the package:**

| You write | You get | Falls back? |
|---|---|---|
| `$wine->name` | the current locale's value | **yes** |
| `$wine->getTranslation('name', 'ka')` | exactly the value stored for `ka` | no |
| `$wine->getTranslation('name', 'ka', fallback: true)` | the value for `ka`, or its fallback | yes |
| `$wine->resolveTranslation('name', 'ka')` | the value **and where it came from** | yes |
| `$wine->getTranslationOrFail('name', 'ka')` | exactly the stored value, or an exception | no |

Attribute access is for **displaying** content: it shows the best available text. Explicit methods are for **working with** data, such as edit forms, exports, completeness checks and APIs. They never invent a value that is not stored.

```php
// Stored: en = "Saperavi", ka = (missing). Current locale: ka.

$wine->name;                                        // "Saperavi" (fallback to English)
$wine->getTranslation('name', 'ka');                // null
$wine->getTranslation('name', 'en');                // "Saperavi"
$wine->getTranslation('name');                      // null (current locale, exact)
$wine->getTranslation('name', 'ka', fallback: true);// "Saperavi"
$wine->hasTranslation('name', 'ka');                // false
```

### Telling originals from fallbacks

`resolveTranslation()` resolves like attribute access does, and reports what happened:

```php
$resolved = $wine->resolveTranslation('name');   // current locale, with fallback

$resolved->value;            // "Saperavi"
$resolved->requestedLocale;  // "ka"
$resolved->locale;           // "en": where the value came from (null when missing)

$resolved->isTranslated();   // false: not stored in the requested locale
$resolved->isFallback();     // true
$resolved->isMissing();      // false: no locale had a value
```

Use it to show a "not yet translated" badge, add a `lang` attribute to fallback text, or skip fallback content in a sitemap.

### When a translation is required

```php
use Tipi\Translations\Exceptions\MissingTranslationException;

$name = $wine->getTranslationOrFail('name', 'ka');                 // exact
$name = $wine->getTranslationOrFail('name', 'ka', fallback: true); // throws only if nothing resolves
```

`MissingTranslationException` is a domain exception, not an HTTP one. Your application decides what a missing translation means:

```php
// A localized page that should 404 without Georgian content:
abort_unless($wine->hasTranslation('name', 'ka'), 404);
```

### Several values at once

```php
$wine->getTranslations('ka');   // ['name' => 'საფერავი']: one locale, missing attributes left out
$wine->getTranslations();       // the current locale
$wine->getAllTranslations();    // ['en' => ['name' => ..., 'description' => ...], 'ka' => [...]]
$wine->getTranslatedLocales();  // ['en', 'ka']: locales with at least one value, in display order
```

Explicit reads accept a locale code or a `Tipi\Support\Locale` object, and default to the current locale. A locale that does not exist in the registry throws Localization's `LocaleNotFoundException`. Inactive locales can be read: their data is still data.

## Missing translations

One rule applies to every storage: **a translation is missing when its value is `null`**.

| Stored situation | `getTranslation()` | `hasTranslation()` | `$wine->name` |
|---|---|---|---|
| The locale has no translation at all | `null` | `false` | falls back |
| The locale has other attributes, not this one | `null` | `false` | falls back |
| The value was set to `null` | `null` | `false` | falls back |
| An empty string `''` | `''` | `true` | `''`, **no** fallback |
| `'0'`, `0`, `false`, `[]` | the value | `true` | the value, no fallback |
| Found through fallback | `null` without `fallback: true` | `false` | the fallback value |

- `null` is never stored. Setting a value to `null` removes it. For JSON storage the locale key is removed, for table storage a row with no values left is deleted, and for shared storage the value's row is deleted. "Has no value" and "was set to null" can't be told apart, so the package doesn't pretend they can.
- Falsy values are real translations. An intentionally empty string stays empty and doesn't show the English text instead.
- Laravel's `ConvertEmptyStringsToNull` middleware turns empty form fields into `null`, so a cleared form field removes the translation and enables fallback. That is usually what you want.

## Fallback

When the requested locale has no value, these locales are tried in order:

1. the **current locale context's default**, then
2. the **global default** locale.

Duplicates and the requested locale itself are skipped. Both are always active locales.

Why this order? Localization lets each interface (context) have its own default locale. Suppose your admin panel runs in an `admin` context that defaults to Georgian, while the site defaults to English. An editor working in German sees the Georgian text first, in the language of the panel they are using, and the English text only if Georgian is missing too. The global default comes last because it is the authoring language: Localization requires every context to support it, so it is the most likely to exist.

```php
// config/tipi/localization.php: locales.default "en"; contexts: web (all locales), admin (en, ka, de; default "ka")
// Stored: en = "Saperavi", ka = "საფერავი". Current locale: de.

$wine->name; // in the "web" context:   "Saperavi"  (de → en)
$wine->name; // in the "admin" context: "საფერავი" (de → ka → en)
```

The current context is whatever Localization says it is: `UseLocaleContext` middleware (or `Localization::contexts()->setCurrent()`) for panels and APIs, and the default context for localized routes, console commands and jobs.

The current locale is `Localization::current()`: the application locale (`App::getLocale()`) when it is an active locale, otherwise the current context's default. Reads follow `App::setLocale()` immediately, with no per-model caching to go stale.

### Custom fallback

Bind your own `FallbackPolicy` to change the chain everywhere: attribute access, `fallback: true` reads and `fallback: true` queries.

```php
use Tipi\Translations\Contracts\FallbackPolicy;

final class RegionalFallbackPolicy implements FallbackPolicy
{
    public function fallbacksFor(string $locale): array
    {
        return match ($locale) {
            'uk' => ['ru', 'en'],
            default => $locale === 'en' ? [] : ['en'],
        };
    }
}

// AppServiceProvider::register()
$this->app->scoped(FallbackPolicy::class, RegionalFallbackPolicy::class);
```

Return `[]` to disable fallback entirely. Laravel's `app.fallback_locale` is not used: Localization owns locales.

The policy is the fallback chain of the `locale` dimension, so content-dimensions' reads and queries (`$wine->at(locale: 'de')`, `whereDimensional()`) use it too. `ContextFallbackPolicy` depends on the current locale context, which doesn't suit content-dimensions' resolved variants (they store the fallback of the context that wrote them): `content-dimensions:status` warns about it. Bind a policy that doesn't implement `ContextualFallbacks` for models with variants.

## Writing translations

Writes are kept on the model and stored by `save()`, like any other attribute change.

```php
$wine = new Wine(['slug' => 'saperavi']);

$wine->setTranslation('name', 'en', 'Saperavi')
    ->setTranslations('ka', ['name' => 'საფერავი', 'description' => 'მშრალი წითელი'])
    ->save();
```

| Method | Effect |
|---|---|
| `$wine->name = 'Saperavi'` | sets the **current** locale |
| `Wine::create([...])`, `$wine->update([...])`, `fill()` | same: translatable keys write the current locale |
| `setTranslation($attribute, $locale, $value)` | sets one value (`null` removes it) |
| `setTranslations($locale, [$attribute => $value])` | sets several values of one locale |
| `fillTranslations([$locale => [$attribute => $value]])` | sets values of several locales; others are untouched |
| `forgetTranslation($attribute, $locale)` | removes one value |
| `forgetTranslations($locale)` | removes every value of a locale |
| `isDirty('name')`, `isClean()`, `wasChanged('name')` | Eloquent's change tracking, aware of translated attributes |
| `getDirtyTranslations()` | the unsaved changes: `[$locale => [$attribute => $value]]` |

```php
// Create a model with translations in several locales:
$wine = (new Wine(['slug' => 'saperavi']))->fillTranslations($request->validated('translations'));
$wine->save();
```

Before saving, reads already see the changes. `refresh()` discards them.

Mass assignment (`create()`, `update()`, `fill()`) follows `$fillable` / `$guarded` as for any attribute, so list translatable attributes in `$fillable` when you use it. `setTranslation()` and `fillTranslations()` are explicit and not subject to mass-assignment rules.

Writes validate eagerly: an attribute that is not translatable throws `AttributeNotTranslatableException`, and a locale that does not exist throws `LocaleNotFoundException`. Any existing locale can be written, **including inactive ones**, so content can be prepared before a locale goes live. Locale contexts don't restrict writes. Contexts narrow what an interface offers, so restrict editors in your forms with the [validation rule](#validation).

### Atomicity

`save()` writes the model and its translations **in one database transaction**. If anything fails (a translation write, a listener, a state update, the commit), nothing is written, and the model's translations are as they were before `save()`: every translation change is still pending, so you can fix the cause and call `save()` again. Column attributes behave as Eloquent's always do. A surrounding `DB::transaction()` is joined as usual. If *that* transaction later rolls back, the model doesn't know, exactly as with any Eloquent attribute.

A `saving`, `creating` or `updating` listener that returns `false` stops the save, and the changes stay pending.

Translations are written as part of Eloquent's own save, not by a wrapper around it. So `save()`, `saveQuietly()`, `saveOrFail()`, `saveOrIgnore()`, `push()`, `update()`, `updateQuietly()`, `create()`, `firstOrCreate()` / `updateOrCreate()` (translatable keys in the *values* argument), `touch()` and model factories all store translations, with or without events.

### Change tracking and model events

Translated attributes take part in Eloquent's change tracking like columns, with and without timestamps:

```php
$wine->setTranslation('name', 'ka', 'საფერავი');

$wine->isDirty();               // true
$wine->isDirty('name');         // true
$wine->getDirtyTranslations();  // ['ka' => ['name' => 'საფერავი']]

$wine->save();

$wine->isClean();               // true
$wine->wasChanged('name');      // true (after an update; inserts don't count, as for columns)
```

A translation-only change is an ordinary Eloquent update in every storage: `saving`, `updating`, `updated` and `saved` fire once each, `updated_at` changes (when the model has timestamps), and `$touches` owners are touched. `discardChanges()` and `refresh()` discard unsaved translations.

`getDirty()`, `getChanges()` and `getOriginal()` stay **column-level**: they describe what Eloquent writes to the model's own table (raw JSON for JSON storage, nothing for table and shared storage). Use `getDirtyTranslations()` and `wasChanged()` for translations.

**Listeners.** The save runs in this order:

| Step | Translations |
|---|---|
| `saving`, then `creating` / `updating` listeners | changes they make are **part of this save** |
| the model row is written, then the translations | |
| `created` / `updated`, then `saved` listeners | already stored; `isDirty('name')`, `wasChanged('name')` and `getDirtyTranslations()` report them, as for columns |
| after `save()` | the model is clean |

Translations a `created`, `updated` or `saved` listener changes **stay pending** for the next `save()`. They are neither written behind your back nor lost, and the model stays dirty until they are saved. To store them in the same request, save from the listener, typically with `saveQuietly()` to avoid re-running your listeners. That nested save writes only the listener's changes.

### Concurrent edits

Concurrent saves of the same model, from separate processes, behave like this on every supported database (on SQLite, see [Read-modify-write](#read-modify-write) for transaction modes):

| Two writers change… | Result |
|---|---|
| different locales | both kept |
| different attributes of one locale | both kept |
| a locale that didn't exist yet | one row (table storage) with both values |
| the same value | the last commit wins |
| one empties a locale, the other adds to it | the added value is kept |
| one deletes the model, the other saves translations | no rows are left; the save fails with `ModelNotFoundException` if the model was gone first |

- **JSON storage** locks the model row, re-reads the JSON columns and applies only the changed values, so concurrent saves are serialized on that row.
- **Table storage** locks the model row, then writes each changed locale with one atomic upsert of the changed columns, and deletes an emptied row only if it is still empty when deleted.
- **Shared storage** locks the model row, then writes every changed value with one atomic upsert (each value is its own row) and deletes removed values. It never reads rows with locks, so writers of *different* models sharing the table don't block each other.

Each storage locks the model's row before writing rows, and `delete()` locks it before deleting them, so a model is never deleted between the check and the write. These rules are tested with concurrent processes on MySQL, PostgreSQL and SQLite (a database file in WAL mode, with `DEFERRED` and `IMMEDIATE` transactions), including many writers on different models of one shared table. A plain `save()` doesn't check what others saved: the same value saved by two editors is last-write-wins, as for any Eloquent attribute. Changes are computed from the model as you loaded it, so setting a value to what *your copy* already holds is no change, even if another process changed it meanwhile. To decide from what is stored *now*, use `lockTranslationsForUpdate()`.

### Read-modify-write

`lockTranslationsForUpdate()` reads, decides and writes in one transaction, without lost updates:

```php
$wine->lockTranslationsForUpdate(function (Wine $wine) use ($expected, $name): void {
    // Exactly what is stored now, read with the model's row locked.
    if ($wine->getTranslation('name', 'ka') !== $expected) {
        throw new NameChangedMeanwhile;
    }

    $wine->setTranslation('name', 'ka', $name);
}); // saved before the lock is released
```

1. It locks the model's row and reads its translations again with locking reads (and drops loaded translation states, so they are read again).
2. It calls the callback with the model, which may change translations, or throw to abort.
3. It saves the model and commits.

Every save of the model locks the same row, so no other save can change its translations between steps 1 and 3, in any storage. Use it for optimistic concurrency (compare with what a user started from, as above), for merges and for appends. It returns what the callback returns.

- It throws `ModelNotFoundException` when the model was deleted, and `LogicException` for a model that isn't saved yet or has unsaved translation changes (they were computed from an older read: save or discard them first).
- When the callback or the save throws, nothing is written and the changes the callback made are discarded, because they were decided from a read whose lock is gone. Call it again to retry.
- Inside your own `DB::transaction()` it uses a savepoint, and the lock lasts until your transaction commits.
- If your transaction read the model before, MySQL and PostgreSQL still hand the callback what is committed now.

**SQLite** has no row locks, and its transactions begin as readers (`DEFERRED`, Laravel's default). The package takes the database's write lock before it reads, so the guarantee holds in every transaction mode:

- Without a surrounding transaction, the callback reads what is stored now, and no other writer commits until it is saved.
- In a surrounding transaction that has already read, another connection may have committed since. Its snapshot is then stale and SQLite won't let it take the write lock, so `lockTranslationsForUpdate()` refuses with `TranslationLockException` **before reading and before calling the callback**. Roll back and retry the surrounding transaction.
- With `'transaction_mode' => 'IMMEDIATE'`, transactions take the write lock when they begin, so the refusal can't happen: other writers wait instead. Use it for SQLite applications with concurrent writers. `DEFERRED` transactions that read before writing also fail at once, rather than wait, when another writer is active (`DeadlockException`).

### Deadlocks and retries

**The package never retries.** `save()` and `delete()` run their transaction once, so their model events, and whatever your listeners do, run once per call. A deadlock or serialization failure reaches your code like any other database error:

- The transaction is rolled back and the translation changes stay pending, so calling `save()` again saves them (and runs the events again, because it is a new save).
- Inside your own `DB::transaction()`, Laravel throws `DeadlockException`. The database has already rolled back the whole transaction, including models saved earlier in it, which still look saved: as with any Eloquent attribute, the model doesn't know.

Saves of one model don't deadlock each other: they queue on its row. Transactions that save **several** models in different orders can deadlock, as any such transactions can. To retry them, retry the whole transaction, which is your decision:

```php
DB::transaction(function () use ($ids, $names, $editors) {
    // Load inside the callback: every attempt starts from the database.
    foreach (Wine::findMany($ids) as $wine) {
        $wine->setTranslation('name', 'ka', $names[$wine->id])->save();
    }

    // Side effects that must happen once: after the commit.
    DB::afterCommit(fn () => Notification::send($editors, new WinesTranslated($ids)));
}, attempts: 3);
```

On every attempt the callback runs again, with all its model events and listeners. Database work is rolled back with the failed attempt, but **side effects outside the database are not**: an email sent or an API called from a `saved` listener happens once per attempt. Run them after the commit: `DB::afterCommit()`, observers with `$afterCommit = true`, events implementing `ShouldDispatchAfterCommit`, or queued jobs dispatched after commit (`afterCommit()`, or `after_commit` in the queue configuration). Those run once, for the attempt that commits. Models loaded outside the callback and saved in an attempt that failed look saved but aren't, so load or re-apply changes inside the callback.

### Other Eloquent behavior

- `replicate()` copies translations, in every storage. Attributes in `$except` are left out.
- A model may define its own `save()`. Translations are still written, but a `save()` declared on the model class replaces the package's, which adds the transaction and the recovery after a failure. Wrap your logic in a `DB::transaction()` if you need both.
- The model and its translation rows must use one database connection, so they share a transaction and lock. Rows follow the model's connection (`Model::on('tenant')`) unless the translation model sets its own, which throws `InvalidTranslatableModelException` on write. The package declares its tables on the configured model's connection; declare them yourself for other connections that use them (see [Database tables](#database-tables)).

## Deleting models

`delete()` deletes the model and the rows that hold its translations (table and shared storage, translation states) **in one transaction**:

- the rows go only once `deleting` listeners allowed the delete, and if anything fails later (the model's row, a `deleted` listener, a surrounding transaction), they are restored with it;
- it works with events disabled (`deleteQuietly()`, `forceDeleteQuietly()`);
- soft deletes keep everything, `restore()` brings the model back with its translations, `forceDelete()` removes them;
- JSON storage needs nothing: the translations are the model's row.

Deletes that bypass Eloquent (query builder, raw SQL) don't touch translation rows. Table storage's foreign key with `cascadeOnDelete()` covers them; for shared storage and states, run [the prune commands](#integrity-without-a-foreign-key).

## Querying

```php
// Current locale, exact value:
Wine::whereTranslation('name', '=', 'საფერავი')->get();

// Explicit locale, any supported operator (=, !=, <>, <, >, <=, >=, like, not like; ilike and not ilike on PostgreSQL):
Wine::whereTranslation('name', 'like', '%sap%', 'en')->get();

// What visitors see: the current locale with fallback:
Wine::whereTranslation('name', 'like', '%sap%', fallback: true)->get();

Wine::where('active', true)->orWhereTranslation('name', '=', 'Saperavi', 'en')->get();

// Presence:
Wine::whereHasTranslation('name', 'ka')->get();          // has a Georgian name
Wine::whereDoesntHaveTranslation('name', 'ka')->get();   // a translator's to-do list

// Ordering: missing values sort last, on every database:
Wine::orderByTranslation('name')->get();
Wine::orderByTranslation('name', 'desc', fallback: true)->get();

// Values without hydrating models, for select options:
Wine::pluckTranslation('name');                        // [id => name] in the current locale
Wine::active()->pluckTranslation('name', 'slug', fallback: true);
```

The same rule as reading applies. Query scopes use the exact locale (the current one by default) unless you pass `fallback: true`, and then they use the same fallback chain as attribute access. Values are always bound, never interpolated. Operators and directions are checked against a fixed list; `ilike` on another database throws `InvalidArgumentException` instead of failing in SQL.

**Every storage gives the same answers on the same database.** Case sensitivity and sort order follow the database:

| Database | `=` | `like` | Case-insensitive search |
|---|---|---|---|
| MySQL | case-insensitive with the default `utf8mb4_*_ci` collation | case-insensitive | `like` |
| PostgreSQL | case-sensitive | case-sensitive | `ilike` |
| SQLite | case-sensitive | case-insensitive for ASCII | `like` |

On MySQL, JSON values are compared with the connection's collation, as table columns created on that connection are, so the storages agree. In queries, fallback works like reads: an empty string is a value and doesn't fall back.

**Numbers compare as numbers.** Table storage compares like its columns (an integer column compares numerically). JSON and shared storage compare by the stored JSON type: a JSON number compared with a number (`10`, `9.5` or a numeric string like `'10'`) compares numerically, and every other value compares as text. `orderByTranslation()` sorts JSON numbers numerically, before text values. So the storages agree for numeric data on every database:

```php
Product::whereTranslation('position', '>', 9)->get();      // 10 and 100, not "9" < "10"
Product::orderByTranslation('position')->get();            // 9, 10, 100
```

Operands must be strings, finite numbers, backed enums (compared by value) or `Stringable` objects, and `like` needs a string. Anything else, such as a boolean or an array, throws `InvalidArgumentException` instead of being compared in some database-specific way. PostgreSQL also rejects a fractional number for an integer column of table storage, as it does with `where()`.

`pluckTranslation()` returns the values a model read would return: cast by the translation model (table storage), or decoded JSON (JSON and shared storage).

MySQL and PostgreSQL normalize JSON objects, so an array value's keys may come back in another order (JSON and shared storage). Compare such values by content, not order.

**Translatable attributes aren't columns.** A `where()`, `whereIn()`, `whereNull()`, `whereColumn()` or `orderBy()` on a translatable attribute throws content-dimensions' `DimensionalColumnQueryException`. JSON storage would compare the whole JSON object, and table storage has no such column, so these queries would fail or silently match nothing. The common trap is `Wine::firstOrCreate(['name' => 'Saperavi'])`, which would create a duplicate on every call. Look models up by a column, and put translatable attributes in the *values* argument. JSON paths such as `where('name->locale:en', ...)` are left alone, and `withoutGlobalScope(DimensionalColumnGuard::class)` skips the check.

Query builder writes (`Wine::query()->update()`, `insert()`, `upsert()`) bypass the model, as in Laravel. They write raw columns, which table and shared storage don't have and JSON storage stores as whole objects. The package doesn't offer bulk translation writes; save models.

## Eager loading and performance

**JSON storage** never queries: translations arrive with the model.

**Table and shared storage** read from the `dimensionalValues` relation. Eager load it when reading many models:

```php
$wines = Wine::withTranslations()->get();         // every locale: 2 queries, however many wines; a no-op for JSON storage
$wines = Wine::with('dimensionalValues')->get();  // the same
$wines = Wine::withDimensionalValues()->get();    // only the rows reads at the current context need
```

Once loaded, every locale is in memory. Reading any locale, with or without fallback, and serializing cost no further queries. Without eager loading, each model loads its rows on first read (N+1). With `Model::preventLazyLoading()`, Laravel reports it as usual. `Model::automaticallyEagerLoadRelationships()` works too.

Writes stay small:

| | New model | Changing an existing model |
|---|---|---|
| JSON | 1 insert | 1 locked read + 1 update |
| Table | 1 insert + 1 upsert | 1 model update (`updated_at`) + 1 row lock + 1 upsert |
| Shared | 1 insert + 1 upsert | 1 model update (`updated_at`) + 1 row lock + 1 upsert |

With [translation states](#translation-states), a save adds one query to load the states (if not loaded) and one insert or update per changed locale whose state changes; the model's row is locked once per save, not again for each state. A table-storage save writes one upsert for each set of changed attributes, so usually one for all changed locales. Removing every value of a locale adds one update and one delete. A shared-storage save writes one upsert for all set values and one delete for all removed values. Deleting a model costs one row lock and one delete per translation table. If the `dimensionalValues` relation was loaded, it is reloaded after the write (one query), so the model shows exactly what is stored.

On SQLite, which has no row locks, each row lock is one more statement: a write that matches no row and takes the database's write lock (see [Read-modify-write](#read-modify-write)).

Unchanged values aren't written. Setting a value back to what is stored is no change at all. On MySQL an upsert can use up auto-increment values without inserting a row, so keep the translation table's default 64-bit `id()`.

**Don't constrain the eager-loaded relation** yourself (`with(['dimensionalValues' => fn ($q) => $q->where('coordinate', 'locale:ka')])`). Translations are read from it, so locales left out would read as missing. `withDimensionalValues()` constrains it safely.

## Serialization and APIs

`toArray()` and `toJson()` serialize translatable attributes exactly like `$wine->name`: the current locale, with fallback. `$hidden`, `$visible` and `makeHidden()` apply as usual. Every storage produces the same output: the raw JSON columns and the value rows are not included (`makeVisible('dimensionalValues')` if you do want the rows, under `dimensional_values`).

For an API that returns every translation, use `getAllTranslations()`. It has the same shape `fillTranslations()` accepts, so a payload round-trips:

```php
return [
    'id' => $wine->id,
    'name' => $wine->name,
    'translations' => $wine->getAllTranslations(),
];
```

Models with unsaved translations survive PHP serialization, for example in queued closures.

## Validation

`Tipi\Translations\Rules\Translations` validates the shape of a translations payload: locales must exist (or belong to a context), and attributes must be translatable. Validate the values with ordinary wildcard rules:

```php
use Tipi\Localization\Facades\Localization;
use Tipi\Translations\Rules\Translations;

$request->validate([
    'slug' => ['required', 'string'],
    'translations' => ['required', new Translations(Wine::class, context: 'admin')],
    'translations.*.name' => ['nullable', 'string', 'max:255'],
    'translations.*.description' => ['nullable', 'string'],
    'translations.'.Localization::locales()->defaultCode().'.name' => ['required'],
]);

$wine->fillTranslations($request->validated('translations'))->save();
```

Authorization is your application's: use policies as for any model. The package doesn't decide who may edit which locale.

## Choosing a storage

| | JSON | Table | Shared |
|---|---|---|---|
| Schema | one JSON column per attribute | a translation table and model per translatable model | one table for every model, migrated once |
| Adding a translatable model or attribute | a column | a table / a column | nothing |
| Reads | no queries | one query per model, or one per batch when eager loaded | same as table |
| Value types | JSON values | the column types, with the translation model's casts | JSON values |
| Database constraints | none per locale | foreign key with cascade, `NOT NULL`, lengths, column types | unique key only; deletes handled by the package |
| Filtering and sorting large sets | JSON extraction per row | indexed subquery per row; columns can be indexed for your own queries | indexed subquery per row and expression |
| Concurrency | writers of one model serialize on its row | per-locale upserts | per-value upserts |
| Cross-model tooling (progress, exports, "missing in Georgian") | per table | per table | one query on one table |
| Best for | small models, settings, taxonomies; fastest reads | content that is searched, sorted or constrained: products, articles | many translatable models, packages and CMS-like apps, translation workflows |

**Measured** with 0.4 (before content-dimensions, whose queries rank candidates in one subquery; see its `docs/query-performance.md`) with the package's benchmark (`vendor/bin/pest tests/Benchmarks`), 20,000 models per storage, two attributes in three locales, and 30,000 other models' rows in the shared table. Median milliseconds:

| | JSON | Table | Shared |
|---|---|---|---|
| Eager load 100 models, read every locale (MySQL / PostgreSQL) | 3 / 1 | 5 / 5 | 8 / 8 |
| `whereTranslation('name', '=', …)` over all models | 6 / 9 | 21 / 14 | 46 / 39 |
| `orderByTranslation()`, first 20 | 23 / 39 | 43 / 28 | 176 / 220 |
| Save one value of an existing model | 1.5 / 1.4 | 2.2 / 2.2 | 2.7 / 2.3 |

Reads of loaded models and writes cost about the same everywhere. Filtering and sorting by translated values scan the models and grow linearly with them in every storage. Shared storage pays most there, because each row needs index lookups into a large table, so sorting thousands of models by a translated value is noticeably slower. Rows of other models in the shared table don't slow these down: lookups use the unique index.

All three have the same API, so you can change a model's storage later without changing the code that uses it (you migrate the data yourself). Models with different storages work side by side.

## Translation states

Optional editorial metadata per translated locale: whether it is **outdated**, an optional **status** from your own enum, unpublished [drafts](#drafts) and [source fingerprints](#sources).

The states live in the package's `translation_states` table: enable it (`states.register_schema`), then generate and run its migration (see [Installation](#installation)).

```php
use Tipi\Translations\Concerns\HasTranslationStates;

#[Translatable(['name', 'description'])]
class Wine extends Model implements TranslatableModel
{
    use HasTableTranslations;
    use HasTranslationStates;
}
```

```php
// After editing the English source text:
$wine->setTranslation('description', 'en', $new)->save();
$wine->markOtherTranslationsOutdated('en');

$wine->isTranslationOutdated('ka');            // true
$wine->getTranslationState('ka')->outdated_at; // since when

$wine->setTranslationStatus('ka', TranslationStatus::Reviewed); // config: states.status_enum
$wine->markTranslationOutdated('ka');
$wine->markTranslationCurrent('ka');
```

States are kept in sync on `save()`. A locale whose translations changed is marked current, because someone just edited it. A translation changed without a new [source](#sources) loses its old one. A locale that lost all its values loses its state, unless it has drafts. An already outdated locale keeps the time it became outdated. States are deleted with the model, and kept on soft delete.

### Drafts

A draft is an **unpublished** value of an attribute in a locale, kept beside the published one: work in progress that readers must not see yet, such as a half-translated document.

```php
$wine->setTranslationDraft('description', 'ka', $partial, source: $fingerprints)->save();

$wine->getTranslation('description', 'ka');            // the published value (or null): never the draft
$wine->description;                                     // published or fallback: never the draft
$wine->getTranslationDraft('description', 'ka');       // $partial
$wine->getTranslationDraftSource('description', 'ka'); // $fingerprints: what the draft was made from
$wine->getTranslationDrafts('ka');                     // ['description' => $partial]

// Publishing is explicit: set the translation and its source, forget the draft.
$wine->setTranslation('description', 'ka', $complete)
    ->setTranslationSource('description', 'ka', $fingerprints)
    ->forgetTranslationDraft('description', 'ka')
    ->save();
```

- Reading translations never sees drafts: attribute access, `getTranslation()`, fallback, `getAllTranslations()`, query scopes and serialization (drafts are hidden on `TranslationState`).
- Drafts are pending until `save()`, which writes them in its transaction with the model's row locked, after the translations. A failed save writes none and keeps them pending. A save with only draft changes doesn't update the model (no timestamps, no `updated` event).
- Drafts of different attributes of a locale merge: each save changes only its own attributes in the locale's state row.
- `lockTranslationsForUpdate()` reads drafts again with locking reads, so a callback can decide from them too; drafts it set are discarded if it fails.
- A draft has its own optional [source](#sources), kept and forgotten with it, so the published value and the draft can each be compared with the current source.
- Writing a translation doesn't forget its draft: an application writing published values while a translator works on a draft never discards the translator's work behind their back.

### Sources

What the published translation was made from, per attribute and locale: any JSON value (a fingerprint of the source text, a revision number, one fingerprint per paragraph), set and compared by the code that translates, to tell when the source changed since. Written like drafts.

```php
$wine->setTranslation('description', 'ka', $translated)
    ->setTranslationSource('description', 'ka', ['0' => md5($paragraph)])
    ->save();

$wine->getTranslationSource('description', 'ka');
```

A source describes one value. A save that changes a translation without setting its source forgets the old source, so an import or other code writing translations never inherits a fingerprint recorded for a different text.

The states table is polymorphic, like shared storage: its `translatable_id` follows [`polymorphic.key_type`](#model-keys-and-morph-types), and [`translations:prune-orphans`](#integrity-without-a-foreign-key) cleans up after deletes that bypass Eloquent.

## Other dimensions

A translatable attribute may vary by other dimensions of content-dimensions too: a bottle name by locale and market, say. Register the other dimension with content-dimensions (its `dimensions` configuration) and declare it beside `#[Translatable]`:

```php
use Tipi\ContentDimensions\Attributes\Dimensional;

#[Translatable(['name', 'bottle_name'])]
#[Dimensional('market', ['bottle_name'])]
class Wine extends Model implements TranslatableModel
{
    use HasTableTranslations;
}
```

**Translation methods address the locale; every other dimension comes from the current context**, as `$wine->at(locale: 'ka')` does. In the Russian market, `getTranslation('bottle_name', 'ka')` reads `locale:ka|market:russia`, `setTranslation()` writes it, `whereTranslation()` compares it, and `getAllTranslations()` shows each locale's values in the current market. `fallback: true` falls back across both dimensions, in content-dimensions' fallback order. Use content-dimensions' methods to address another market (`$wine->at(locale: 'ka', market: 'georgia')`, `getDimensionalValue()`, `whereDimensional()`).

- **States** cover every value of their locale, in any market: a change of a bottle name at `locale:ka|market:russia` marks `ka` current, and a locale keeps its state while any market has a value. `markOtherTranslationsOutdated()` marks the locales that have a value in any market.
- **Drafts and sources** are per value, like translations: in the Russian market, `setTranslationDraft('bottle_name', 'ka', …)` keeps a draft of `locale:ka|market:russia`, and publishing it leaves the other markets' drafts alone. They are stored in the locale's state under the attribute and the rest of its coordinate (`bottle_name@market:russia`); attributes that vary by the locale alone keep their names (`description`). `getTranslationDrafts('ka')` returns the drafts in the current market.
- **`copyTranslations(from: 'de', to: 'de-AT')`** copies a locale's values in every market (and the values of attributes that vary by the locale alone). Values already in the target locale are kept unless `overwrite: true`.

The locale dimension lists every locale of Localization's registry with its name (content-dimensions' `ListsValues`: `Dimensions::values('locale')`), for interfaces that let people choose among dimensions' values.

Everything else of content-dimensions works on translatable models as is: write helpers (`copyDimensionalValues()`, `inheritDimensionalValues()`), `getDimensionalChanges()`, dimensional relations, resolved variants. Locale codes must fit content-dimensions' coordinates (letters, digits, `.`, `_` and `-`), which Localization's configured codes do.

## Common mistakes and edge cases

- **Filling edit forms with `$wine->name`.** It returns the fallback text when the locale is missing, and saving the form would store English text as the Georgian translation. Fill forms with `getTranslation($attribute, $locale)` or `getTranslations($locale)`.
- **Assigning in the wrong locale.** `$wine->name = ...` and `Wine::create(['name' => ...])` write the *current* locale, which in an admin panel is the editor's interface language. Use `setTranslation()` / `fillTranslations()` when the target locale isn't the current one.
- **`null` vs `''`.** `''` is a translation and blocks fallback. Clear a value with `null` (empty form fields already arrive as `null`).
- **Constraining eager loads** of `dimensionalValues` yourself makes the left-out locales read as missing: use `withDimensionalValues()`.
- **Overriding `save()`** on a translatable model: call `parent::save($options)`. Translations are written either way, but a `save()` declared on the model class replaces the package's transaction and failure recovery. Prefer model events.
- **Looking up by a translatable attribute** with `where()` or `firstOrCreate()` throws: use `whereTranslation()`, and pass translations in `firstOrCreate()`'s second argument.
- **Casting JSON translation columns** (`'name' => 'array'`) is unnecessary and should be removed: the trait reads and writes those columns itself.
- **Locales removed from the registry.** Their stored data can't be read or written by locale (`LocaleNotFoundException`) but still appears in `getAllTranslations()`, so you can migrate or clean it up.
- **Stale models.** A model shows what it loaded, like any Eloquent model, until it is saved or refreshed. Saving never overwrites other processes' locales or attributes. After a save, a JSON-storage model shows the merged columns, and a table-storage model with loaded `dimensionalValues` reloads them.
- **UUID or ULID keys** with shared storage or translation states: set [`polymorphic.key_type`](#model-keys-and-morph-types) before generating the migration. Use `'string'` if your models mix key types.
- **Renaming a model class** with shared storage or states strands its rows unless the type is in the morph map. Map translatable models from the start.
- **Bulk deletes** (`Model::query()->delete()`) skip the package: run `content-dimensions:prune-orphans` for shared storage and `translations:prune-orphans` for states.

## Configuration

`config/tipi/translations.php` (publish with `--tag=translations-config`, read under `tipi.translations`) configures the package's own table, for translation states. Shared storage is configured in content-dimensions (`config/tipi/content-dimensions.php`, `shared`). Every group may be overridden partially: options you leave out keep the defaults, also with `php artisan config:cache`.

```php
'states' => [
    'register_schema' => false,                                // true: declare the table with DB Schema
    'model' => \Tipi\Translations\Models\TranslationState::class,  // or a subclass: its table and connection
    'status_enum' => null,                                     // a backed enum class, e.g. App\Enums\TranslationStatus::class
],

'polymorphic' => [
    'key_type' => null, // 'int', 'uuid', 'ulid' or 'string'; null follows Laravel's default
],
```

The configuration is validated as a whole when it is first used (never while the application boots, and not at all by requests that only read JSON or table storage). Unknown keys and values of the wrong type throw `InvalidTranslationsConfigurationException` naming the key: nothing is cast, so `'register_schema' => 1` is an error, not `true`. Code that needs the configuration depends on its objects (`Config\TranslationsConfig` and its groups `StatesConfig` and `PolymorphicConfig`, each bound in the container) instead of reading `config()`. A `shared` group, which 0.4 had, is refused with a pointer to content-dimensions.

## Public API

Supported, and changed only in a new minor version before 1.0 (with an upgrade note):

| Area | API |
|---|---|
| Models | `Attributes\Translatable`, `Contracts\TranslatableModel`, the traits `Concerns\HasJsonTranslations`, `HasTableTranslations`, `HasSharedTableTranslations` and `HasTranslationStates` with their public methods and query scopes, `Models\TranslationState` |
| Reading and fallback | `ResolvedTranslation`, `Contracts\FallbackPolicy`, `ContextFallbackPolicy`, `LocaleDimension` |
| Validation | `Rules\Translations` |
| Configuration | `config/tipi/translations.php`, `Config\TranslationsConfig`, `StatesConfig`, `PolymorphicConfig`, `Support\MorphKeyType` (cases, `stateSchema()`) |
| Schemas | `Schemas\TranslationStateColumns`, `Schemas\MorphKeys\*MorphKey`, the concrete `Schemas\*KeyTranslationStateSchema` classes (to reference by class) |
| Commands | `translations:prune-orphans` and `translations:upgrade`, with their options |
| Exceptions | everything in `Exceptions`, all implementing `TranslationException`. `MissingTranslationException`, `AttributeNotTranslatableException` and `TranslationLockException` extend content-dimensions' `MissingDimensionalValueException`, `AttributeNotDimensionalException` and `DimensionalLockException` |

Everything marked `@internal` is not: the hooks `HasTranslationStates` adds to your models for content-dimensions, `TranslationLocales`, `StringKeyMorphMany`, `TranslatableAttributes`, `Schemas\ConfiguredTable`, `Concerns\ValidatesConfiguration`, the command classes, and `MorphKeyType`'s key checks. Don't call or override them. What content-dimensions provides is its public API, documented in its README.

## Upgrading from 0.4

0.5 stores translations in content-dimensions' formats: JSON keys and table coordinates are prefixed with the dimension (`{"locale:en": …}`), and shared storage uses content-dimensions' table. `php artisan translations:upgrade` converts what 0.4 stored, in place; running it again changes nothing. The steps are in the [CHANGELOG](CHANGELOG.md#upgrading-from-04).

## Development

The suite needs the `pcntl`, `posix` and `pdo_sqlite` extensions, plus `pdo_mysql` and `pdo_pgsql` for those databases.

```bash
composer check             # Pint + the suite on in-memory SQLite: the everyday check

docker compose up -d --wait
composer check:all         # Pint + the suite on SQLite, SQLite 3.37, MySQL 8.4, PostgreSQL 15 and 18
composer test:pgsql        # one engine: test:sqlite337, test:mysql, test:pgsql, test:pgsql18
docker compose down
```

`compose.yaml` starts MySQL 8.4 (port 33071), PostgreSQL 15 (54325) and PostgreSQL 18 (54328), each with a `tipi_translations` database and the `tipi_translations_secondary` database of the `secondary` connection. `test:sqlite337` runs the suite in a Docker image whose PHP is linked against SQLite 3.37.2 (`tests/Support/sqlite337`). To use other servers, set `TRANSLATIONS_TEST_DB` (`sqlite`, `mysql` or `pgsql`) and `TRANSLATIONS_TEST_DB_HOST`, `_PORT`, `_DATABASE`, `_USERNAME` and `_PASSWORD`, then run `vendor/bin/pest`. Any other `TRANSLATIONS_TEST_DB` value is an error, and a test checks that the server reached is the one named and a supported version.

Every test starts from tables created the way an application creates them: migrations generated by `schema:generate` from the package schemas, Localization's schemas and the fixture schemas (`tests/Fixtures/Schemas`), then run with `migrate`. Nothing is skipped on any engine (`--fail-on-skipped`): the concurrency tests run writers in separate processes, on SQLite against a database file in WAL mode with Laravel's default `DEFERRED` transactions. Where SQLite's single writer makes a row-lock scenario impossible, SQLite variants assert what it does instead: `IMMEDIATE` transactions queue, `DEFERRED` ones fail whole and losing nothing, and a stale surrounding transaction is refused before the callback runs. CI runs every engine on every push.

`vendor/bin/pest tests/Benchmarks` compares the storages on the configured database (`BENCH_MODELS` and `BENCH_NOISE` set the data size).

## License

MIT

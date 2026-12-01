<?php

declare(strict_types=1);

use Tipi\Translations\Models\Translation;
use Tipi\Translations\Models\TranslationState;

/*
|--------------------------------------------------------------------------
| Tipi Translations
|--------------------------------------------------------------------------
|
| Published to config/tipi/translations.php and read under the
| "tipi.translations" key. Every group may be overridden partially: keys
| left out keep the package defaults.
|
| JSON storage (HasJsonTranslations) and table storage
| (HasTableTranslations) use your own columns and tables and need nothing
| here: with the defaults, the package declares no tables. The groups
| below configure the package's own tables, for the features that use
| them.
|
*/

return [

    /*
    |--------------------------------------------------------------------------
    | Shared Table Storage
    |--------------------------------------------------------------------------
    |
    | Used by models with the HasSharedTableTranslations trait: one table for
    | every model, one row per model, locale and attribute.
    |
    | "model" must extend the package's Translation model. Its table and
    | connection are the table and connection the package reads, writes and
    | declares; extend the model to change them.
    |
    | "register_schema": set it to true when you use shared storage, so the
    | package declares the table with laravel-tipi/db-schema and
    | "php artisan schema:generate" creates it. Leave it false when you
    | declare the table with a schema of your own (Schemas\TranslationColumns).
    |
    */

    'shared' => [
        'register_schema' => false,

        'model' => Translation::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Translation States
    |--------------------------------------------------------------------------
    |
    | Used by models with the HasTranslationStates trait: per locale, whether
    | the translation is outdated, an optional status, drafts and sources.
    |
    | "register_schema", "model": like the shared table's, for the package's
    | TranslationState model. "status_enum" is an optional backed enum for
    | statuses (for example Draft / Review / Published); null disables them.
    |
    */

    'states' => [
        'register_schema' => false,

        'model' => TranslationState::class,

        'status_enum' => null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Polymorphic Keys
    |--------------------------------------------------------------------------
    |
    | "key_type" is the type of the translatable_id column of both tables
    | above: "int", "uuid", "ulid", or "string" when your translatable models
    | mix key types. Null follows Laravel's default morph key type
    | (Schema::morphUsingUuids() / morphUsingUlids()).
    |
    | The schemas and the relations both read it: change it only together
    | with the columns (php artisan schema:generate).
    |
    */

    'polymorphic' => [
        'key_type' => null,
    ],

];

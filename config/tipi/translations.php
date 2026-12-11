<?php

declare(strict_types=1);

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
| Translations are stored by laravel-tipi/content-dimensions: JSON and
| table storage use your own columns and tables, shared storage
| (HasSharedTableTranslations) is configured in
| config/tipi/content-dimensions.php ("shared"). The groups below
| configure the package's own table, for translation states.
|
*/

return [

    /*
    |--------------------------------------------------------------------------
    | Translation States
    |--------------------------------------------------------------------------
    |
    | Used by models with the HasTranslationStates trait: per locale, whether
    | the translation is outdated, an optional status, drafts and sources.
    |
    | "model" must extend the package's TranslationState model. Its table and
    | connection are the table and connection the package reads, writes and
    | declares; extend the model to change them.
    |
    | "register_schema": set it to true when you use states, so the package
    | declares the table with laravel-tipi/db-schema and
    | "php artisan schema:generate" creates it. Leave it false when you
    | declare the table with a schema of your own
    | (Schemas\TranslationStateColumns).
    |
    | "status_enum" is an optional backed enum for statuses (for example
    | Draft / Review / Published); null disables them.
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
    | "key_type" is the type of the translatable_id column of the states
    | table: "int", "uuid", "ulid", or "string" when your translatable models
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

<?php

declare(strict_types=1);

namespace Tipi\Translations\Schemas;

use Tipi\DbSchema\Attributes\Column;
use Tipi\DbSchema\Attributes\Id;
use Tipi\DbSchema\Attributes\Timestamps;
use Tipi\DbSchema\Attributes\Unique;
use Tipi\DbSchema\Schema;

/**
 * The shared translations table's columns (HasSharedTableTranslations):
 * one row per model, locale and attribute, the value as JSON.
 *
 * The translatable_id column comes from one of the MorphKeys traits, for
 * the configured key type. Applications that declare the table
 * themselves (shared.register_schema false) extend this class and use
 * the trait of their key type.
 *
 * The unique key finds a model's rows and makes each value unique, so
 * concurrent writers update one row instead of adding two. Attribute
 * arguments cannot follow a configured table name, so it is named after
 * the package; the name is correct for any table name.
 */
#[Timestamps]
#[Unique(columns: ['translatable_type', 'translatable_id', 'locale_code', 'attribute'], name: 'tipi_translations_owner_unique')]
abstract class TranslationColumns extends Schema
{
    #[Id]
    public int $id;

    #[Column(length: 255)]
    public string $translatable_type;

    #[Column(length: 16)]
    public string $locale_code;

    #[Column(length: 64)]
    public string $attribute;

    #[Column(type: 'json', nullable: false)]
    public mixed $value;
}

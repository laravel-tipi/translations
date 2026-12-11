<?php

declare(strict_types=1);

namespace Tipi\Translations\Schemas;

use DateTimeInterface;
use Tipi\DbSchema\Attributes\Column;
use Tipi\DbSchema\Attributes\Id;
use Tipi\DbSchema\Attributes\Timestamps;
use Tipi\DbSchema\Attributes\Unique;
use Tipi\DbSchema\Schema;

/**
 * The translation states table's columns (HasTranslationStates): one row
 * per model and locale with its workflow data: status, outdated flag,
 * drafts and source fingerprints.
 *
 * translatable_id comes from one of the MorphKeys traits, for the
 * configured key type, and the unique key (one state per model and
 * locale) is named after the package.
 */
#[Timestamps]
#[Unique(columns: ['translatable_type', 'translatable_id', 'locale_code'], name: 'tipi_translation_states_owner_unique')]
abstract class TranslationStateColumns extends Schema
{
    #[Id]
    public int $id;

    #[Column(length: 255)]
    public string $translatable_type;

    #[Column(length: 16)]
    public string $locale_code;

    #[Column(length: 255)]
    public ?string $status;

    #[Column(type: 'timestamp')]
    public ?DateTimeInterface $outdated_at;

    /** Unpublished drafts: attribute => {value, source}. Never read as translations. */
    #[Column(type: 'json')]
    public ?array $drafts;

    /** What each published translation was made from: attribute => source. */
    #[Column(type: 'json')]
    public ?array $sources;
}

<?php

declare(strict_types=1);

namespace Tipi\Translations\Tests\Fixtures\Schemas;

use Tipi\DbSchema\Attributes\Check;
use Tipi\DbSchema\Attributes\Column;
use Tipi\DbSchema\Attributes\ForeignId;
use Tipi\DbSchema\Attributes\ForeignKey;
use Tipi\DbSchema\Attributes\Id;
use Tipi\DbSchema\Attributes\Table;
use Tipi\DbSchema\Attributes\Timestamps;
use Tipi\DbSchema\Attributes\Unique;
use Tipi\DbSchema\Schema;

/**
 * Table storage with a cascading foreign key and typed columns.
 */
#[Table('cast_article_translations')]
#[Timestamps]
#[Unique(columns: ['cast_article_id', 'locale_code'])]
final class CastArticleTranslationSchema extends Schema
{
    #[Id]
    public int $id;

    #[ForeignId]
    #[ForeignKey(on: CastArticleSchema::class, onDelete: 'cascade')]
    public int $cast_article_id;

    #[Column(length: 12)]
    public string $locale_code;

    #[Column(type: 'json')]
    public ?array $content;

    #[Column(type: 'integer')]
    #[Check('position >= 0')]
    public ?int $position;
}

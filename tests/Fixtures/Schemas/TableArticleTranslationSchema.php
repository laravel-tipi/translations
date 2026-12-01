<?php

declare(strict_types=1);

namespace Tipi\Translations\Tests\Fixtures\Schemas;

use Tipi\DbSchema\Attributes\Column;
use Tipi\DbSchema\Attributes\ForeignId;
use Tipi\DbSchema\Attributes\Id;
use Tipi\DbSchema\Attributes\Table;
use Tipi\DbSchema\Attributes\Timestamps;
use Tipi\DbSchema\Attributes\Unique;
use Tipi\DbSchema\Schema;

/**
 * Table storage without a foreign key: rows of deleted owners stay
 * unless the model deletes them.
 */
#[Table('table_article_translations')]
#[Timestamps]
#[Unique(columns: ['table_article_id', 'locale_code'])]
final class TableArticleTranslationSchema extends Schema
{
    #[Id]
    public int $id;

    #[ForeignId]
    public int $table_article_id;

    #[Column(length: 12)]
    public string $locale_code;

    #[Column(length: 255)]
    public ?string $title;

    #[Column(type: 'text')]
    public ?string $body;
}

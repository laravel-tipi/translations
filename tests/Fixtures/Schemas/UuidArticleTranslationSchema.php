<?php

declare(strict_types=1);

namespace Tipi\Translations\Tests\Fixtures\Schemas;

use Tipi\DbSchema\Attributes\Column;
use Tipi\DbSchema\Attributes\ForeignKey;
use Tipi\DbSchema\Attributes\Id;
use Tipi\DbSchema\Attributes\Table;
use Tipi\DbSchema\Attributes\Timestamps;
use Tipi\DbSchema\Attributes\Unique;
use Tipi\DbSchema\Schema;

#[Table('uuid_article_translations')]
#[Timestamps]
#[Unique(columns: ['uuid_article_id', 'locale_code'])]
final class UuidArticleTranslationSchema extends Schema
{
    #[Id]
    #[Column(type: 'uuid')]
    public string $id;

    #[Column(type: 'uuid')]
    #[ForeignKey(on: UuidArticleSchema::class, onDelete: 'cascade')]
    public string $uuid_article_id;

    #[Column(length: 12)]
    public string $locale_code;

    #[Column(length: 255)]
    public ?string $title;
}

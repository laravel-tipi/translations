<?php

declare(strict_types=1);

namespace Tipi\Translations\Tests\Fixtures\Schemas;

use Tipi\DbSchema\Attributes\Column;
use Tipi\DbSchema\Attributes\Id;
use Tipi\DbSchema\Attributes\SoftDeletes;
use Tipi\DbSchema\Attributes\Table;
use Tipi\DbSchema\Attributes\Timestamps;
use Tipi\DbSchema\Schema;

/**
 * JSON storage: one JSON column per translatable attribute.
 */
#[Table('json_articles')]
#[Timestamps]
#[SoftDeletes]
final class JsonArticleSchema extends Schema
{
    #[Id]
    public int $id;

    #[Column(length: 255)]
    public ?string $slug;

    #[Column(type: 'json')]
    public ?array $title;

    #[Column(type: 'json')]
    public ?array $body;
}

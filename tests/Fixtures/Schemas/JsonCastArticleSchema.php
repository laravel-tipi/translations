<?php

declare(strict_types=1);

namespace Tipi\Translations\Tests\Fixtures\Schemas;

use Tipi\DbSchema\Attributes\Column;
use Tipi\DbSchema\Attributes\Id;
use Tipi\DbSchema\Attributes\Table;
use Tipi\DbSchema\Attributes\Timestamps;
use Tipi\DbSchema\Schema;

#[Table('json_cast_articles')]
#[Timestamps]
final class JsonCastArticleSchema extends Schema
{
    #[Id]
    public int $id;

    #[Column(type: 'json')]
    public ?array $content;

    #[Column(type: 'json')]
    public ?array $position;
}

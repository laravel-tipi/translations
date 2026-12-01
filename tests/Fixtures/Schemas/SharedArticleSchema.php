<?php

declare(strict_types=1);

namespace Tipi\Translations\Tests\Fixtures\Schemas;

use Tipi\DbSchema\Attributes\Column;
use Tipi\DbSchema\Attributes\ForeignId;
use Tipi\DbSchema\Attributes\Id;
use Tipi\DbSchema\Attributes\SoftDeletes;
use Tipi\DbSchema\Attributes\Table;
use Tipi\DbSchema\Attributes\Timestamps;
use Tipi\DbSchema\Schema;

#[Table('shared_articles')]
#[Timestamps]
#[SoftDeletes]
final class SharedArticleSchema extends Schema
{
    #[Id]
    public int $id;

    #[ForeignId]
    public ?int $parent_id;

    #[Column(length: 255)]
    public ?string $slug;
}

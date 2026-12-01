<?php

declare(strict_types=1);

namespace Tipi\Translations\Tests\Fixtures\Schemas;

use Tipi\DbSchema\Attributes\Column;
use Tipi\DbSchema\Attributes\Id;
use Tipi\DbSchema\Attributes\Table;
use Tipi\DbSchema\Attributes\Timestamps;
use Tipi\DbSchema\Schema;

#[Table('uuid_shared_articles')]
#[Timestamps]
final class UuidSharedArticleSchema extends Schema
{
    #[Id]
    #[Column(type: 'uuid')]
    public string $id;
}

<?php

declare(strict_types=1);

namespace Tipi\Translations\Tests\Fixtures\Schemas;

use Tipi\DbSchema\Attributes\Column;
use Tipi\DbSchema\Attributes\Id;
use Tipi\DbSchema\Attributes\Table;
use Tipi\DbSchema\Attributes\Timestamps;
use Tipi\DbSchema\Schema;

#[Table('ulid_shared_articles')]
#[Timestamps]
final class UlidSharedArticleSchema extends Schema
{
    #[Id]
    #[Column(type: 'ulid')]
    public string $id;
}

<?php

declare(strict_types=1);

namespace Tipi\Translations\Tests\Fixtures\Schemas;

use Tipi\DbSchema\Attributes\Id;
use Tipi\DbSchema\Attributes\Table;
use Tipi\DbSchema\Attributes\Timestamps;
use Tipi\DbSchema\Schema;

#[Table('shared_cast_articles')]
#[Timestamps]
final class SharedCastArticleSchema extends Schema
{
    #[Id]
    public int $id;
}

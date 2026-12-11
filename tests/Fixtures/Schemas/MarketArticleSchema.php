<?php

declare(strict_types=1);

namespace Tipi\Translations\Tests\Fixtures\Schemas;

use Tipi\DbSchema\Attributes\Column;
use Tipi\DbSchema\Attributes\Id;
use Tipi\DbSchema\Attributes\Table;
use Tipi\DbSchema\Attributes\Timestamps;
use Tipi\DbSchema\Schema;

/**
 * JSON storage of an attribute that varies by locale and market.
 */
#[Table('market_articles')]
#[Timestamps]
final class MarketArticleSchema extends Schema
{
    #[Id]
    public int $id;

    #[Column(type: 'json')]
    public ?array $title;

    #[Column(type: 'json')]
    public ?array $bottle_name;
}

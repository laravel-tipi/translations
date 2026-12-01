<?php

declare(strict_types=1);

namespace Tipi\Translations\Schemas\MorphKeys;

use Tipi\DbSchema\Attributes\ForeignId;

/**
 * The translatable_id column for integers: BIGINT UNSIGNED on MySQL, bigint on PostgreSQL, integer on SQLite.
 */
trait IntegerMorphKey
{
    #[ForeignId]
    public int $translatable_id;
}

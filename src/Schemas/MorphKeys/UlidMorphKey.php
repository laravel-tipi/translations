<?php

declare(strict_types=1);

namespace Tipi\Translations\Schemas\MorphKeys;

use Tipi\DbSchema\Attributes\Column;

/**
 * The translatable_id column for ULIDs: CHAR(26) on MySQL, character(26) on PostgreSQL.
 */
trait UlidMorphKey
{
    #[Column(type: 'ulid')]
    public string $translatable_id;
}

<?php

declare(strict_types=1);

namespace Tipi\Translations\Schemas\MorphKeys;

use Tipi\DbSchema\Attributes\Column;

/**
 * The translatable_id column for UUIDs: CHAR(36) on MySQL, uuid on PostgreSQL.
 */
trait UuidMorphKey
{
    #[Column(type: 'uuid')]
    public string $translatable_id;
}

<?php

declare(strict_types=1);

namespace Tipi\Translations\Schemas\MorphKeys;

use Tipi\DbSchema\Attributes\Column;
use Tipi\Translations\Support\MorphKeyType;

/**
 * The translatable_id column for any key, stored as a string of at most
 * 64 characters: for models that mix integer, UUID, ULID or other keys.
 */
trait StringMorphKey
{
    #[Column(length: MorphKeyType::STRING_LENGTH)]
    public string $translatable_id;
}

<?php

declare(strict_types=1);

namespace Tipi\Translations\Schemas;

use Tipi\DbSchema\TableMetadata;
use Tipi\Translations\Schemas\MorphKeys\UlidMorphKey;

/**
 * The package's translation states table for "ulid" keys: the configured
 * model's table and connection. Registered when states.register_schema is
 * true and polymorphic.key_type resolves to "ulid".
 */
final class UlidKeyTranslationStateSchema extends TranslationStateColumns
{
    use UlidMorphKey;

    public static function tableMetadata(): TableMetadata
    {
        return ConfiguredTable::states();
    }
}

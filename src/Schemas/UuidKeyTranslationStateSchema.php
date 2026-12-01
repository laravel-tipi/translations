<?php

declare(strict_types=1);

namespace Tipi\Translations\Schemas;

use Tipi\DbSchema\TableMetadata;
use Tipi\Translations\Schemas\MorphKeys\UuidMorphKey;

/**
 * The package's translation states table for "uuid" keys: the configured
 * model's table and connection. Registered when states.register_schema is
 * true and polymorphic.key_type resolves to "uuid".
 */
final class UuidKeyTranslationStateSchema extends TranslationStateColumns
{
    use UuidMorphKey;

    public static function tableMetadata(): TableMetadata
    {
        return ConfiguredTable::states();
    }
}

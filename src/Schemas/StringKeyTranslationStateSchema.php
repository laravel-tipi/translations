<?php

declare(strict_types=1);

namespace Tipi\Translations\Schemas;

use Tipi\DbSchema\TableMetadata;
use Tipi\Translations\Schemas\MorphKeys\StringMorphKey;

/**
 * The package's translation states table for "string" keys: the configured
 * model's table and connection. Registered when states.register_schema is
 * true and polymorphic.key_type resolves to "string".
 */
final class StringKeyTranslationStateSchema extends TranslationStateColumns
{
    use StringMorphKey;

    public static function tableMetadata(): TableMetadata
    {
        return ConfiguredTable::states();
    }
}

<?php

declare(strict_types=1);

namespace Tipi\Translations\Schemas;

use Tipi\DbSchema\TableMetadata;
use Tipi\Translations\Schemas\MorphKeys\IntegerMorphKey;

/**
 * The package's shared translations table for "int" keys: the configured
 * model's table and connection. Registered when shared.register_schema is
 * true and polymorphic.key_type resolves to "int".
 */
final class IntegerKeyTranslationSchema extends TranslationColumns
{
    use IntegerMorphKey;

    public static function tableMetadata(): TableMetadata
    {
        return ConfiguredTable::shared();
    }
}

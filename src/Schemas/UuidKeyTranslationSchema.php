<?php

declare(strict_types=1);

namespace Tipi\Translations\Schemas;

use Tipi\DbSchema\TableMetadata;
use Tipi\Translations\Schemas\MorphKeys\UuidMorphKey;

/**
 * The package's shared translations table for "uuid" keys: the configured
 * model's table and connection. Registered when shared.register_schema is
 * true and polymorphic.key_type resolves to "uuid".
 */
final class UuidKeyTranslationSchema extends TranslationColumns
{
    use UuidMorphKey;

    public static function tableMetadata(): TableMetadata
    {
        return ConfiguredTable::shared();
    }
}

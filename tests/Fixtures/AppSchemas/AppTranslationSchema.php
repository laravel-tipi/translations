<?php

declare(strict_types=1);

namespace Tipi\Translations\Tests\Fixtures\AppSchemas;

use Tipi\DbSchema\Attributes\Column;
use Tipi\DbSchema\Attributes\Table;
use Tipi\Translations\Schemas\MorphKeys\IntegerMorphKey;
use Tipi\Translations\Schemas\TranslationColumns;

/**
 * An application that owns the shared translations table, with a column
 * of its own.
 */
#[Table('translations')]
final class AppTranslationSchema extends TranslationColumns
{
    use IntegerMorphKey;

    #[Column(length: 32)]
    public ?string $reviewer;
}

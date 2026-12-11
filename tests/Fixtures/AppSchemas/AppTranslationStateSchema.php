<?php

declare(strict_types=1);

namespace Tipi\Translations\Tests\Fixtures\AppSchemas;

use Tipi\DbSchema\Attributes\Column;
use Tipi\DbSchema\Attributes\Table;
use Tipi\Translations\Schemas\MorphKeys\IntegerMorphKey;
use Tipi\Translations\Schemas\TranslationStateColumns;

/**
 * An application that owns the translation states table, with a column
 * of its own.
 */
#[Table('translation_states')]
final class AppTranslationStateSchema extends TranslationStateColumns
{
    use IntegerMorphKey;

    #[Column(length: 32)]
    public ?string $reviewer;
}

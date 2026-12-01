<?php

declare(strict_types=1);

namespace Tipi\Translations\Tests\Fixtures\Models;

use Tipi\Translations\Models\TranslationState;

/**
 * Translation states in another table, on the "secondary" connection.
 */
class SecondaryTranslationState extends TranslationState
{
    protected $connection = 'secondary';

    protected $table = 'wine_translation_states';
}

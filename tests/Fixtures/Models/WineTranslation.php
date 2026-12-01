<?php

declare(strict_types=1);

namespace Tipi\Translations\Tests\Fixtures\Models;

use Tipi\Translations\Models\Translation;

/**
 * A translation model with its own table.
 */
class WineTranslation extends Translation
{
    protected $table = 'wine_translations';
}

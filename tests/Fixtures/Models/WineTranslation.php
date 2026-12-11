<?php

declare(strict_types=1);

namespace Tipi\Translations\Tests\Fixtures\Models;

use Tipi\ContentDimensions\Models\DimensionalValue;

/**
 * A translation model with its own table.
 */
class WineTranslation extends DimensionalValue
{
    protected $table = 'wine_translations';
}

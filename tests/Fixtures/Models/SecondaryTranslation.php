<?php

declare(strict_types=1);

namespace Tipi\Translations\Tests\Fixtures\Models;

use Tipi\ContentDimensions\Models\DimensionalValue;

/**
 * Shared translations in another table, on the "secondary" connection.
 */
class SecondaryTranslation extends DimensionalValue
{
    protected $connection = 'secondary';

    protected $table = 'wine_translations';
}

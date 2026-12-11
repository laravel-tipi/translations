<?php

declare(strict_types=1);

namespace Tipi\Translations\Tests\Fixtures\Models;

use Tipi\ContentDimensions\Models\DimensionalValue;

/**
 * A translation model pinned to another connection than its owners.
 */
class ElsewhereTranslation extends DimensionalValue
{
    protected $connection = 'elsewhere';
}

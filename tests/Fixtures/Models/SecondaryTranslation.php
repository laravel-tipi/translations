<?php

declare(strict_types=1);

namespace Tipi\Translations\Tests\Fixtures\Models;

use Tipi\Translations\Models\Translation;

/**
 * Shared translations in another table, on the "secondary" connection.
 */
class SecondaryTranslation extends Translation
{
    protected $connection = 'secondary';

    protected $table = 'wine_translations';
}

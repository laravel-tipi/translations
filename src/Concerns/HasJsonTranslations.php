<?php

declare(strict_types=1);

namespace Tipi\Translations\Concerns;

use Illuminate\Database\Eloquent\Model;
use Tipi\ContentDimensions\Concerns\HasJsonDimensions;

/**
 * Stores each translatable attribute in a JSON column on the model's own
 * table: content-dimensions' JSON storage (HasJsonDimensions), an object
 * keyed by coordinate: {"locale:en": "Saperavi", "locale:ka": "საფერავი"}.
 *
 * - Reading never queries the database.
 * - Missing values are never stored: setting null removes the key, and a
 *   column without values is stored as NULL.
 * - Queries compare by the stored JSON type: numbers as numbers, other
 *   values as text in the connection's collation, like table columns.
 * - Saving merges the changed values into a freshly locked copy of the
 *   columns, so concurrent edits of different locales are not lost.
 *
 * Do not add casts for the translatable columns.
 *
 * @mixin Model
 */
trait HasJsonTranslations
{
    use HasJsonDimensions;
    use HasTranslations;
}

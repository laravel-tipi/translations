<?php

declare(strict_types=1);

namespace Tipi\Translations\Concerns;

use Illuminate\Database\Eloquent\Model;
use Tipi\ContentDimensions\Concerns\HasSharedTableDimensions;

/**
 * Stores translations in one table shared by every model that uses it:
 * content-dimensions' shared storage (HasSharedTableDimensions), one row
 * per model, attribute and coordinate, the value as JSON. The table is
 * configured in content-dimensions (tipi.content-dimensions.shared).
 *
 * - The rows are the dimensionalValues() relation. withTranslations()
 *   loads all of them, withDimensionalValues() only those that reads at
 *   the current context need.
 * - Values keep their JSON type, like JSON storage; queries compare them
 *   the same way.
 * - Missing values are never stored: setting null deletes the row.
 * - Rows are deleted with the model (not on soft delete), in one
 *   transaction. There is no foreign key: content-dimensions:prune-orphans
 *   deletes the rows of models deleted without Eloquent.
 * - The rows are hidden from toArray(); translated attributes are
 *   serialized instead.
 *
 * @mixin Model
 */
trait HasSharedTableTranslations
{
    use HasSharedTableDimensions;
    use HasTranslations;
}

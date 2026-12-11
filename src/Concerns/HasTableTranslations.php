<?php

declare(strict_types=1);

namespace Tipi\Translations\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Tipi\ContentDimensions\Concerns\HasTableDimensions;
use Tipi\Translations\Exceptions\InvalidTranslatableModelException;

/**
 * Stores translations in a dedicated table: content-dimensions' table
 * storage (HasTableDimensions), with one row per coordinate ("locale:en",
 * or "locale:en|market:russia" for attributes that vary by a market too):
 * the model's foreign key, a "coordinate" column and one column per
 * translatable attribute.
 *
 * - The rows are the dimensionalValues() relation, read through the
 *   translation model (Wine → WineTranslation), so its casts apply.
 *   withTranslations() loads all of them, withDimensionalValues() only
 *   those that reads at the current context need.
 * - A row without any value is deleted.
 * - Rows are deleted with the model (not on soft delete), in one
 *   transaction. A foreign key with cascade also covers deletes that
 *   bypass the model.
 * - The rows are hidden from toArray(); translated attributes are
 *   serialized instead.
 *
 * @mixin Model
 */
trait HasTableTranslations
{
    use HasTableDimensions;
    use HasTranslations;

    /**
     * The translation rows. By convention the translation model is the
     * model's class name followed by "Translation" (Wine → WineTranslation).
     * Define this relation on the model to use another one.
     *
     * Constrain it only through withDimensionalValues(): translations are
     * read from it, so other partial lists read as missing translations.
     *
     * @return HasMany<Model, $this>
     */
    public function dimensionalValues(): HasMany
    {
        $translationModel = static::class.'Translation';

        if (! class_exists($translationModel)) {
            throw InvalidTranslatableModelException::missingTranslationModel(static::class, $translationModel);
        }

        return $this->hasMany($translationModel);
    }
}

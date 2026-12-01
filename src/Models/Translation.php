<?php

declare(strict_types=1);

namespace Tipi\Translations\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * One translated value of shared table storage: one attribute of one
 * model in one locale. The value is JSON, so it keeps its type.
 *
 * Rows are written by the translatable models; use this model to read
 * them across models (reports, exports), not to change them.
 *
 * Extend it and set [tipi.translations.shared.model] to use another table
 * or connection: the package reads, writes and declares the model's table.
 *
 * @property string $translatable_type
 * @property int|string $translatable_id
 * @property string $locale_code
 * @property string $attribute
 * @property mixed $value
 */
class Translation extends Model
{
    protected $table = 'translations';

    protected $guarded = [];

    /**
     * @return MorphTo<Model, $this>
     */
    public function translatable(): MorphTo
    {
        return $this->morphTo();
    }

    protected function casts(): array
    {
        return ['value' => 'json'];
    }
}

<?php

declare(strict_types=1);

namespace Tipi\Translations\Models;

use BackedEnum;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Tipi\Translations\Config\StatesConfig;

/**
 * Editorial state of one locale of one translatable model: an optional
 * status, since when the translation is outdated, unpublished drafts and
 * the sources translations were made from.
 *
 * Extend it and set [tipi.translations.states.model] to use another table
 * or connection: the package reads, writes and declares the model's table.
 *
 * @property string $locale_code
 * @property BackedEnum|string|null $status
 * @property CarbonImmutable|null $outdated_at
 * @property array<string, array{value: mixed, source: mixed}>|null $drafts
 * @property array<string, mixed>|null $sources
 */
class TranslationState extends Model
{
    protected $table = 'translation_states';

    protected $guarded = [];

    /**
     * Drafts are unpublished content: never part of serialized output.
     *
     * @var list<string>
     */
    protected $hidden = ['drafts', 'sources'];

    /**
     * @return MorphTo<Model, $this>
     */
    public function translatable(): MorphTo
    {
        return $this->morphTo();
    }

    public function isOutdated(): bool
    {
        return $this->outdated_at !== null;
    }

    /**
     * The configured status enum ([tipi.translations.states.status_enum]),
     * or null when statuses are not used.
     *
     * @return class-string<BackedEnum>|null
     */
    public static function statusEnum(): ?string
    {
        return resolve(StatesConfig::class)->statusEnum;
    }

    protected function casts(): array
    {
        $enum = static::statusEnum();

        return [
            'outdated_at' => 'immutable_datetime',
            'drafts' => 'array',
            'sources' => 'array',
            ...($enum === null ? [] : ['status' => $enum]),
        ];
    }
}

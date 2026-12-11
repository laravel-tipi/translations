<?php

declare(strict_types=1);

namespace Tipi\Translations\Attributes;

use Attribute;
use Tipi\ContentDimensions\Attributes\Dimensional;

/**
 * Declares which attributes of an Eloquent model are translatable: the
 * attributes that vary by the locale dimension.
 *
 *     #[Translatable(['name', 'description'])]
 *     class Wine extends Model implements TranslatableModel
 *     {
 *         use HasTableTranslations;
 *     }
 *
 * It is #[Dimensional('locale', [...])] of laravel-tipi/content-dimensions,
 * so an attribute may vary by other dimensions too:
 *
 *     #[Translatable(['name', 'bottle_name'])]
 *     #[Dimensional('market', ['bottle_name'])]
 *
 * Subclasses inherit the declaration of their closest declaring parent.
 */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class Translatable extends Dimensional
{
    public const string DIMENSION = 'locale';

    /**
     * @param  list<string>  $attributes
     */
    public function __construct(array $attributes)
    {
        parent::__construct(self::DIMENSION, $attributes);
    }
}

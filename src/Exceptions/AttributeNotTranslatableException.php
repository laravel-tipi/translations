<?php

declare(strict_types=1);

namespace Tipi\Translations\Exceptions;

use Tipi\ContentDimensions\Exceptions\AttributeNotDimensionalException;

/**
 * The attribute isn't declared #[Translatable]. It is content-dimensions'
 * AttributeNotDimensionalException, so handlers of either catch it.
 */
final class AttributeNotTranslatableException extends AttributeNotDimensionalException implements TranslationException
{
    /**
     * @param  class-string  $model
     */
    public function __construct(
        public readonly string $model,
        string $attribute,
    ) {
        parent::__construct($model, $attribute);

        $this->message = "Attribute [{$attribute}] is not translatable on model [{$model}].";
    }
}

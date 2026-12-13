<?php

declare(strict_types=1);

namespace Tipi\Translations\Exceptions;

use Illuminate\Database\Eloquent\Model;
use Tipi\ContentDimensions\Exceptions\MissingDimensionalValueException;
use Tipi\Translations\Attributes\Translatable;

/**
 * A translation was required (getTranslationOrFail) but has no value.
 *
 * This is a domain exception, not an HTTP one: the application decides
 * whether a missing translation means a 404, a redirect or something else.
 *
 * It is content-dimensions' MissingDimensionalValueException, at the
 * locale's coordinate ("locale:ka"), so handlers of either catch it.
 */
final class MissingTranslationException extends MissingDimensionalValueException implements TranslationException
{
    /**
     * @param  class-string<Model>  $model
     */
    public function __construct(
        string $model,
        mixed $key,
        string $attribute,
        public readonly string $locale,
        bool $fallback,
    ) {
        parent::__construct($model, $key, $attribute, Translatable::DIMENSION.':'.$locale, $fallback);

        $this->message = sprintf(
            'Translation [%s] for locale [%s] is missing on model [%s]%s%s.',
            $attribute,
            $locale,
            $model,
            $key === null ? '' : " with key [{$key}]",
            $fallback ? ', including its fallback locales' : '',
        );
    }
}

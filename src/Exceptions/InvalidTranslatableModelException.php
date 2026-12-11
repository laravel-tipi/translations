<?php

declare(strict_types=1);

namespace Tipi\Translations\Exceptions;

use LogicException;

/**
 * A model is not set up correctly for translations.
 */
final class InvalidTranslatableModelException extends LogicException implements TranslationException
{
    public static function missingTranslationModel(string $model, string $translationModel): self
    {
        return new self(sprintf(
            'Model [%s] stores translations in a table, but [%s] does not exist. Create it, or define a dimensionalValues() HasMany relation on the model.',
            $model,
            $translationModel,
        ));
    }

    public static function unsupportedKey(string $model, string $reason): self
    {
        return new self("Model [{$model}] cannot use the polymorphic translation tables: {$reason}. See [tipi.translations.polymorphic.key_type].");
    }

    public static function connectionMismatch(string $model, string $related, string $connection, string $relatedConnection): self
    {
        return new self(sprintf(
            'Model [%s] is on the [%s] connection, but its translation rows ([%s]) are on [%s]. Both must use one connection, so they are written in one transaction.',
            $model,
            $connection,
            $related,
            $relatedConnection,
        ));
    }

    public static function stateOfMultiDimensionalAttribute(string $model, string $attribute): self
    {
        return new self("Drafts and sources are kept per attribute and locale, but [{$attribute}] of model [{$model}] varies by other dimensions too.");
    }

    public static function invalidStatus(string $reason): self
    {
        return new self("Invalid translation status: {$reason}.");
    }
}

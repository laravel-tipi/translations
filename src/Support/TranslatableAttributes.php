<?php

declare(strict_types=1);

namespace Tipi\Translations\Support;

use Tipi\ContentDimensions\DimensionRegistry;
use Tipi\ContentDimensions\Exceptions\InvalidDimensionalModelException;
use Tipi\Translations\Attributes\Translatable;

/**
 * A model's translatable attributes: those that vary by the locale
 * dimension, read from its content-dimensions declaration.
 *
 * @internal
 */
final class TranslatableAttributes
{
    /**
     * @var array<class-string, array<string, list<string>>>
     */
    private static array $declarations = [];

    /**
     * @param  class-string  $class
     * @return array<string, true> attribute => true, in declaration order
     *
     * @throws InvalidDimensionalModelException
     */
    public static function of(string $class): array
    {
        return array_fill_keys(array_keys(self::dimensions($class)), true);
    }

    /**
     * Whether the attribute varies by the locale and nothing else.
     *
     * @param  class-string  $class
     */
    public static function variesByLocaleAlone(string $class, string $attribute): bool
    {
        return (self::dimensions($class)[$attribute] ?? null) === [Translatable::DIMENSION];
    }

    /**
     * @param  class-string  $class
     * @return array<string, list<string>> translatable attribute => its dimensions
     */
    private static function dimensions(string $class): array
    {
        if (isset(self::$declarations[$class])) {
            return self::$declarations[$class];
        }

        $model = app(DimensionRegistry::class)->model($class);
        $attributes = [];

        foreach ($model->attributes() as $attribute) {
            $dimensions = $model->dimensionsOf($attribute);

            if (in_array(Translatable::DIMENSION, $dimensions, true)) {
                $attributes[$attribute] = $dimensions;
            }
        }

        return self::$declarations[$class] = $attributes;
    }
}

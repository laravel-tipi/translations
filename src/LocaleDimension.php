<?php

declare(strict_types=1);

namespace Tipi\Translations;

use Closure;
use Illuminate\Contracts\Foundation\Application;
use Tipi\ContentDimensions\Contracts\ContextualFallbacks;
use Tipi\ContentDimensions\Contracts\Dimension;
use Tipi\ContentDimensions\Contracts\ListsValues;
use Tipi\ContentDimensions\Contracts\ValidatesValues;
use Tipi\Localization\LocaleRegistry;
use Tipi\Support\Locale;
use Tipi\Translations\Attributes\Translatable;
use Tipi\Translations\Contracts\FallbackPolicy;

/**
 * The locale dimension of laravel-tipi/content-dimensions, registered by
 * the package: Localization's current locale, the fallback policy's
 * chain, and any locale of the global registry (active or not, so content
 * can be prepared before a locale is activated), listed with their
 * names for interfaces that let people choose one.
 *
 * Applications don't list it in content-dimensions' "dimensions"
 * configuration. Its key, "locale", is what #[Translatable] declares.
 */
final readonly class LocaleDimension implements ContextualFallbacks, Dimension, ListsValues, ValidatesValues
{
    public function __construct(
        private Application $app,
        private TranslationLocales $locales,
        private LocaleRegistry $registry,
        private FallbackPolicy $fallback,
    ) {}

    public function key(): string
    {
        return Translatable::DIMENSION;
    }

    /**
     * Follows App::setLocale() and App::withLocale().
     */
    public function current(): string
    {
        return $this->locales->current();
    }

    public function fallbacks(string $value): array
    {
        return $this->locales->fallbacks($value);
    }

    public function has(string $value): bool
    {
        return $this->registry->find($value) !== null;
    }

    public function label(): string
    {
        return 'Locale';
    }

    /**
     * Every locale of the global registry, active or not, in display
     * order, with its name.
     */
    public function values(): array
    {
        return $this->registry->all()->map(static fn (Locale $locale): string => $locale->name)->all();
    }

    public function within(string $value, Closure $callback): mixed
    {
        $previous = $this->app->getLocale();
        $this->app->setLocale($value);

        try {
            return $callback();
        } finally {
            $this->app->setLocale($previous);
        }
    }

    /**
     * $wine->name = … writes the current locale.
     */
    public function allowsImplicitWrites(): bool
    {
        return true;
    }

    /**
     * Whether the fallback policy depends on the locale context (the
     * default ContextFallbackPolicy does): variants need one that doesn't.
     */
    public function fallbacksDependOnContext(): bool
    {
        return $this->fallback instanceof ContextualFallbacks && $this->fallback->fallbacksDependOnContext();
    }
}

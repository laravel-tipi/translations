<?php

declare(strict_types=1);

use Tipi\ContentDimensions\DimensionRegistry;
use Tipi\Translations\Contracts\FallbackPolicy;
use Tipi\Translations\Exceptions\AttributeNotTranslatableException;
use Tipi\Translations\Exceptions\InvalidTranslatableModelException;
use Tipi\Translations\LocaleDimension;
use Tipi\Translations\Tests\Fixtures\Dimensions\MarketDimension;
use Tipi\Translations\Tests\Fixtures\Models\JsonArticle;
use Tipi\Translations\Tests\Fixtures\Models\MarketArticle;
use Tipi\Translations\TranslationLocales;

/*
 | Translations are the locale dimension of laravel-tipi/content-dimensions.
 | Translation methods address the locale; every other dimension an
 | attribute varies by (here, the bottle name's market) comes from the
 | current context.
 */

beforeEach(function (): void {
    app(DimensionRegistry::class)->register(new MarketDimension);
});

function useMarket(string $market): void
{
    $dimension = app(DimensionRegistry::class)->get('market');
    assert($dimension instanceof MarketDimension);
    $dimension->current = $market;
}

/**
 * An article with an English title and bottle names for the default
 * market and Russia.
 */
function marketArticle(): MarketArticle
{
    $article = new MarketArticle;
    $article->setTranslation('title', 'en', 'Saperavi')->setTranslation('bottle_name', 'en', 'Saperavi Reserve');

    useMarket('russia');
    $article->setTranslation('bottle_name', 'en', 'Saperavi Russia')->save();
    useMarket('default');

    return reload($article);
}

describe('the locale dimension', function (): void {
    it('is registered with content-dimensions', function (): void {
        $dimension = app(DimensionRegistry::class)->get('locale');

        expect($dimension)->toBeInstanceOf(LocaleDimension::class)
            ->and($dimension->current())->toBe('en')
            ->and($dimension->allowsImplicitWrites())->toBeTrue()
            ->and((new JsonArticle)->getModelDimensions()->dimensionsOf('title'))->toBe(['locale']);
    });

    it('follows the application locale, Localization\'s registry and the fallback policy', function (): void {
        $dimension = app(DimensionRegistry::class)->get('locale');
        useLocale('ka');

        expect($dimension->current())->toBe('ka')
            ->and($dimension->within('de', fn () => app()->getLocale()))->toBe('de')
            ->and(app()->getLocale())->toBe('ka')
            ->and($dimension->has('fr'))->toBeTrue()
            ->and($dimension->has('xx'))->toBeFalse()
            ->and($dimension->fallbacks('de'))->toBe(['en']);

        useContext('admin');

        expect($dimension->fallbacks('de'))->toBe(['ka', 'en']);
    });

    it('restores the locale when the callback throws', function (): void {
        $dimension = app(DimensionRegistry::class)->get('locale');

        expect(fn () => $dimension->within('ka', fn () => throw new RuntimeException('Failed.')))->toThrow(RuntimeException::class)
            ->and(app()->getLocale())->toBe('en');
    });

    it('reports whether its fallbacks depend on the locale context', function (): void {
        expect(app(DimensionRegistry::class)->get('locale')->fallbacksDependOnContext())->toBeTrue();

        app()->instance(FallbackPolicy::class, new class implements FallbackPolicy
        {
            public function fallbacksFor(string $locale): array
            {
                return $locale === 'en' ? [] : ['en'];
            }
        });
        app()->forgetInstance(TranslationLocales::class);
        app()->forgetInstance(DimensionRegistry::class);

        $dimension = app(DimensionRegistry::class)->get('locale');

        expect($dimension->fallbacksDependOnContext())->toBeFalse()
            ->and($dimension->fallbacks('ka'))->toBe(['en']);
    });

    it('reads at a locale with content-dimensions\' own methods', function (): void {
        $article = article(JsonArticle::class, ['en' => ['title' => 'Saperavi'], 'ka' => ['title' => 'საფერავი']]);

        expect($article->at(locale: 'ka')->get('title'))->toBe('საფერავი')
            ->and($article->getDimensionalValue('title', ['locale' => 'en']))->toBe('Saperavi')
            ->and(JsonArticle::whereDimensional('title', '=', 'საფერავი', ['locale' => 'ka'])->count())->toBe(1);
    });
});

describe('attributes that vary by other dimensions too', function (): void {
    it('reads and writes the value of the current context', function (): void {
        $article = marketArticle();

        expect($article->getDimensionalValues())->toBe([
            'locale:en' => ['title' => 'Saperavi'],
            'locale:en|market:default' => ['bottle_name' => 'Saperavi Reserve'],
            'locale:en|market:russia' => ['bottle_name' => 'Saperavi Russia'],
        ])
            ->and($article->getTranslation('bottle_name', 'en'))->toBe('Saperavi Reserve')
            ->and($article->getTranslations('en'))->toBe(['title' => 'Saperavi', 'bottle_name' => 'Saperavi Reserve'])
            ->and($article->getAllTranslations())->toBe(['en' => ['title' => 'Saperavi', 'bottle_name' => 'Saperavi Reserve']]);

        useMarket('russia');

        expect($article->getTranslation('bottle_name', 'en'))->toBe('Saperavi Russia')
            ->and($article->bottle_name)->toBe('Saperavi Russia')
            ->and($article->getAllTranslations())->toBe(['en' => ['title' => 'Saperavi', 'bottle_name' => 'Saperavi Russia']]);

        useMarket('georgia');

        expect($article->getTranslation('bottle_name', 'en'))->toBeNull()
            ->and($article->hasTranslation('bottle_name', 'en'))->toBeFalse()
            ->and($article->getTranslation('bottle_name', 'en', fallback: true))->toBe('Saperavi Reserve')
            ->and($article->getAllTranslations())->toBe(['en' => ['title' => 'Saperavi']]);
    });

    it('reports the locale a resolved value came from, whatever market it fell back to', function (): void {
        $article = marketArticle();
        useMarket('georgia');
        useLocale('ka');

        $resolved = $article->resolveTranslation('bottle_name');

        expect($resolved->locale)->toBe('en')
            ->and($resolved->requestedLocale)->toBe('ka')
            ->and($resolved->isFallback())->toBeTrue()
            ->and($resolved->value)->toBe('Saperavi Reserve');
    });

    it('queries the value of the current context', function (): void {
        marketArticle();

        useMarket('russia');

        expect(MarketArticle::whereTranslation('bottle_name', '=', 'Saperavi Russia', 'en')->count())->toBe(1)
            ->and(MarketArticle::pluckTranslation('bottle_name', locale: 'en')->values()->all())->toBe(['Saperavi Russia']);

        useMarket('georgia');

        expect(MarketArticle::whereTranslation('bottle_name', '=', 'Saperavi Russia', 'en')->count())->toBe(0)
            ->and(MarketArticle::whereDoesntHaveTranslation('bottle_name', 'en')->count())->toBe(1)
            ->and(MarketArticle::whereTranslation('bottle_name', '=', 'Saperavi Reserve', 'en', fallback: true)->count())->toBe(1);
    });

    it('copies a locale\'s values in every context', function (): void {
        $article = marketArticle();
        $article->setTranslation('title', 'ka', 'საფერავი')->save();

        $article->copyTranslations(from: 'en', to: 'de')->copyTranslations(from: 'en', to: 'ka')->save();

        expect(reload($article)->getDimensionalValues())->toBe([
            'locale:de' => ['title' => 'Saperavi'],
            'locale:de|market:default' => ['bottle_name' => 'Saperavi Reserve'],
            'locale:de|market:russia' => ['bottle_name' => 'Saperavi Russia'],
            'locale:en' => ['title' => 'Saperavi'],
            'locale:en|market:default' => ['bottle_name' => 'Saperavi Reserve'],
            'locale:en|market:russia' => ['bottle_name' => 'Saperavi Russia'],
            // Values already in the target locale are kept.
            'locale:ka' => ['title' => 'საფერავი'],
            'locale:ka|market:default' => ['bottle_name' => 'Saperavi Reserve'],
            'locale:ka|market:russia' => ['bottle_name' => 'Saperavi Russia'],
        ]);

        $article->copyTranslations(from: 'en', to: 'ka', attributes: ['title'], overwrite: true)->save();

        expect(reload($article)->getTranslation('title', 'ka'))->toBe('Saperavi')
            ->and(fn () => $article->copyTranslations('en', 'de', ['slug']))->toThrow(AttributeNotTranslatableException::class);
    });

    it('keeps one state per locale, covering every market', function (): void {
        $article = marketArticle();
        $article->markTranslationOutdated('en');

        // A change in one market marks the locale current.
        useMarket('russia');
        $article->setTranslation('bottle_name', 'en', 'Saperavi Russia 2020')->save();

        expect($article->isTranslationOutdated('en'))->toBeFalse();

        // A locale keeps its state while any market has a value.
        $article->setTranslation('bottle_name', 'ka', 'საფერავი რუსეთი')->save();
        $article->markTranslationOutdated('ka');
        useMarket('default');
        $article->setTranslation('bottle_name', 'ka', 'საფერავი')->save();
        $article->forgetTranslation('bottle_name', 'ka')->save();

        expect($article->getTranslationState('ka'))->not->toBeNull();

        useMarket('russia');
        $article->forgetTranslation('bottle_name', 'ka')->save();

        expect($article->getTranslationState('ka'))->toBeNull()
            ->and(reload($article)->getTranslationState('ka'))->toBeNull();
    });

    it('marks the other locales outdated, whatever market their values are in', function (): void {
        $article = marketArticle();

        useMarket('russia');
        $article->setTranslation('bottle_name', 'ka', 'საფერავი რუსეთი')->save();
        useMarket('default');

        $article->markOtherTranslationsOutdated('en');

        expect($article->isTranslationOutdated('ka'))->toBeTrue()
            ->and($article->isTranslationOutdated('en'))->toBeFalse();
    });

    it('keeps drafts and sources for attributes that vary by the locale alone', function (Closure $call): void {
        expect(fn () => $call(new MarketArticle))->toThrow(InvalidTranslatableModelException::class, '[bottle_name] of model ['.MarketArticle::class.'] varies by other dimensions too');
    })->with([
        'setTranslationDraft' => [fn (MarketArticle $article) => $article->setTranslationDraft('bottle_name', 'en', 'Draft')],
        'getTranslationDraft' => [fn (MarketArticle $article) => $article->getTranslationDraft('bottle_name', 'en')],
        'setTranslationSource' => [fn (MarketArticle $article) => $article->setTranslationSource('bottle_name', 'en', 'abc')],
        'getTranslationSource' => [fn (MarketArticle $article) => $article->getTranslationSource('bottle_name', 'en')],
    ]);

    it('still keeps drafts of the model\'s other attributes', function (): void {
        $article = marketArticle();
        $article->setTranslationDraft('title', 'ka', 'საფერავი')->save();

        expect(reload($article)->getTranslationDraft('title', 'ka'))->toBe('საფერავი');
    });
});

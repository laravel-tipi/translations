<?php

declare(strict_types=1);

use Tipi\ContentDimensions\DimensionRegistry;
use Tipi\ContentDimensions\Exceptions\AttributeNotDimensionalException;
use Tipi\ContentDimensions\Exceptions\DimensionalLockException;
use Tipi\ContentDimensions\Exceptions\MissingDimensionalValueException;
use Tipi\Localization\LocaleRegistry;
use Tipi\Translations\Contracts\FallbackPolicy;
use Tipi\Translations\Exceptions\AttributeNotTranslatableException;
use Tipi\Translations\Exceptions\MissingTranslationException;
use Tipi\Translations\Exceptions\TranslationLockException;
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

    it('lists every locale of the registry with its name', function (): void {
        $values = app(DimensionRegistry::class)->values('locale');
        $registry = app(LocaleRegistry::class);

        expect(app(DimensionRegistry::class)->get('locale')->label())->toBe('Locale')
            ->and(array_keys($values))->toBe($registry->all()->keys()->all())
            ->and($values['ka'])->toBe($registry->get('ka')->name)
            // Inactive locales too, as has() accepts them.
            ->and(array_keys($values))->toContain(...$registry->all()->reject->isActive()->keys()->all());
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

    it('throws exceptions that content-dimensions\' handlers catch too', function (): void {
        $article = article(JsonArticle::class, ['en' => ['title' => 'Saperavi']]);

        expect(fn () => $article->getTranslationOrFail('title', 'ka'))->toThrow(MissingDimensionalValueException::class, 'Translation [title] for locale [ka] is missing')
            ->and(fn () => $article->getTranslation('slug', 'en'))->toThrow(AttributeNotDimensionalException::class, 'Attribute [slug] is not translatable')
            ->and(new TranslationLockException(JsonArticle::class, 1))->toBeInstanceOf(DimensionalLockException::class);

        try {
            $article->getTranslationOrFail('title', 'ka');
        } catch (MissingTranslationException $exception) {
            expect($exception->coordinate)->toBe('locale:ka')
                ->and($exception->locale)->toBe('ka');
        }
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

    it('keeps drafts per market, under the attribute and the rest of its coordinate', function (): void {
        $article = marketArticle();
        $article->setTranslationDraft('bottle_name', 'ka', 'საფერავი რეზერვი', ['en' => 'a'])->setTranslationDraft('title', 'ka', 'საფერავი');
        useMarket('russia');
        $article->setTranslationDraft('bottle_name', 'ka', 'საფერავი რუსეთი', ['en' => 'b'])->save();

        $state = reload($article)->getTranslationState('ka');

        expect($state->drafts)->toEqual([
            'bottle_name@market:default' => ['value' => 'საფერავი რეზერვი', 'source' => ['en' => 'a']],
            'bottle_name@market:russia' => ['value' => 'საფერავი რუსეთი', 'source' => ['en' => 'b']],
            'title' => ['value' => 'საფერავი', 'source' => null],
        ]);

        $article = reload($article);

        expect($article->getTranslationDraft('bottle_name', 'ka'))->toBe('საფერავი რუსეთი')
            ->and($article->getTranslationDraftSource('bottle_name', 'ka'))->toBe(['en' => 'b'])
            ->and($article->getTranslationDrafts('ka'))->toBe(['title' => 'საფერავი', 'bottle_name' => 'საფერავი რუსეთი']);

        useMarket('georgia');

        expect($article->hasTranslationDraft('bottle_name', 'ka'))->toBeFalse()
            ->and($article->getTranslationDrafts('ka'))->toBe(['title' => 'საფერავი']);

        useMarket('default');

        expect($article->getTranslationDraft('bottle_name', 'ka'))->toBe('საფერავი რეზერვი');
    });

    it('publishes a market\'s draft without touching the other markets\'', function (): void {
        $article = marketArticle();
        $article->setTranslationDraft('bottle_name', 'ka', 'საფერავი რეზერვი');
        useMarket('russia');
        $article->setTranslationDraft('bottle_name', 'ka', 'საფერავი რუსეთი')->save();

        $article->setTranslation('bottle_name', 'ka', 'საფერავი რუსეთი')
            ->setTranslationSource('bottle_name', 'ka', ['en' => 'b'])
            ->forgetTranslationDraft('bottle_name', 'ka')
            ->save();

        $article = reload($article);

        expect($article->getTranslation('bottle_name', 'ka'))->toBe('საფერავი რუსეთი')
            ->and($article->hasTranslationDraft('bottle_name', 'ka'))->toBeFalse()
            ->and($article->getTranslationSource('bottle_name', 'ka'))->toBe(['en' => 'b']);

        useMarket('default');

        expect($article->getTranslation('bottle_name', 'ka'))->toBeNull()
            ->and($article->getTranslationDraft('bottle_name', 'ka'))->toBe('საფერავი რეზერვი')
            ->and($article->getTranslationSource('bottle_name', 'ka'))->toBeNull();
    });

    it('forgets the source of a value changed in one market only', function (): void {
        $article = marketArticle();
        $article->setTranslation('bottle_name', 'ka', 'საფერავი')->setTranslationSource('bottle_name', 'ka', 'default source');
        useMarket('russia');
        $article->setTranslation('bottle_name', 'ka', 'საფერავი რუსეთი')->setTranslationSource('bottle_name', 'ka', 'russia source')->save();

        // Changed without a new source.
        $article->setTranslation('bottle_name', 'ka', 'საფერავი რუსეთი 2020')->save();
        $article = reload($article);

        expect($article->getTranslationSource('bottle_name', 'ka'))->toBeNull();

        useMarket('default');

        expect($article->getTranslationSource('bottle_name', 'ka'))->toBe('default source');

        // Removed: its source goes with it.
        $article->forgetTranslation('bottle_name', 'ka')->save();

        expect(reload($article)->getTranslationState('ka')->sources)->toBeNull();
    });

    it('keeps a locale\'s state while a draft is left in any market', function (): void {
        $article = marketArticle();
        useMarket('russia');
        $article->setTranslation('bottle_name', 'ka', 'საფერავი რუსეთი')->save();
        $article->setTranslationDraft('bottle_name', 'ka', 'საფერავი რუსეთი 2020')->save();
        $article->markTranslationOutdated('ka');

        $article->forgetTranslation('bottle_name', 'ka')->save();
        $state = reload($article)->getTranslationState('ka');

        expect($state)->not->toBeNull()
            ->and($state->isOutdated())->toBeFalse()
            ->and(array_keys($state->drafts))->toBe(['bottle_name@market:russia']);
    });

    it('keeps the drafts of every market across a lock', function (): void {
        $article = marketArticle();
        useMarket('russia');
        $article->setTranslationDraft('bottle_name', 'ka', 'საფერავი რუსეთი')->save();

        $article = reload($article);
        $article->lockTranslationsForUpdate(function (MarketArticle $locked): void {
            expect($locked->getTranslationDraft('bottle_name', 'ka'))->toBe('საფერავი რუსეთი');

            $locked->setTranslation('bottle_name', 'ka', 'საფერავი რუსეთი')->forgetTranslationDraft('bottle_name', 'ka')->save();
        });

        expect(reload($article)->getTranslation('bottle_name', 'ka'))->toBe('საფერავი რუსეთი')
            ->and(reload($article)->getTranslationState('ka')->drafts)->toBeNull();
    });

    it('reads drafts and sources stored by 0.5 for attributes that vary by the locale alone', function (): void {
        $article = marketArticle();
        $article->translationStates()->create(['locale_code' => 'ka', 'drafts' => ['title' => ['value' => 'საფერავი', 'source' => 'x']], 'sources' => ['title' => 'y']]);

        $article = reload($article);

        expect($article->getTranslationDraft('title', 'ka'))->toBe('საფერავი')
            ->and($article->getTranslationDraftSource('title', 'ka'))->toBe('x')
            ->and($article->getTranslationSource('title', 'ka'))->toBe('y');
    });

    it('still keeps drafts of the model\'s other attributes', function (): void {
        $article = marketArticle();
        $article->setTranslationDraft('title', 'ka', 'საფერავი')->save();

        expect(reload($article)->getTranslationDraft('title', 'ka'))->toBe('საფერავი');
    });
});

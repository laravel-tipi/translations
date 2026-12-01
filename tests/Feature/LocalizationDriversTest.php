<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Validator;
use Tipi\Localization\Actions\CreateLocale;
use Tipi\Localization\Actions\CreateLocaleContext;
use Tipi\Localization\Data\CreateLocaleContextData;
use Tipi\Localization\Data\CreateLocaleData;
use Tipi\Localization\Exceptions\LocaleNotFoundException;
use Tipi\Translations\Rules\Translations;
use Tipi\Translations\Tests\Fixtures\Models\JsonArticle;

/*
 | Translations read Localization only through its public API (the current
 | locale, the registry, the current context), so they behave the same with
 | every combination of Localization's storage drivers. The locales
 | (en, ka, de, fr in display order; default en) and the contexts ("web"
 | with every locale, the default; "admin" with en, ka, de, default ka) are
 | the same in each combination, created through Localization's actions
 | when they are stored.
 */

dataset('localization drivers', [
    'config locales, config contexts' => ['config', 'config'],
    'database locales, config contexts' => ['database', 'config'],
    'config locales, database contexts' => ['config', 'database'],
    'database locales, database contexts' => ['database', 'database'],
]);

function useLocalizationDrivers(string $locales, string $contexts): void
{
    test()->configureLocalization([
        'locales.driver' => $locales,
        'contexts.driver' => $contexts,
        'contexts.definitions' => $contexts === 'config'
            ? ['web' => ['locales' => '*'], 'admin' => ['locales' => ['en', 'ka', 'de'], 'default' => 'ka']]
            : ['web' => ['locales' => '*']],
    ]);

    if ($locales === 'database') {
        foreach (['en' => 'English', 'ka' => 'Georgian', 'de' => 'German', 'fr' => 'French'] as $code => $name) {
            resolve(CreateLocale::class)->execute(new CreateLocaleData(code: $code, name: $name, nativeName: $name, active: true));
        }
    }

    if ($contexts === 'database') {
        resolve(CreateLocaleContext::class)->execute(new CreateLocaleContextData(name: 'admin', locales: ['en', 'ka', 'de'], default: 'ka'));
    }

    // Start from fresh registries, as a new request does.
    test()->configureLocalization([]);
}

it('falls back to the current context\'s default, then the global default', function (string $class, string $locales, string $contexts): void {
    useLocalizationDrivers($locales, $contexts);

    $article = reload(article($class, ['en' => ['title' => 'Saperavi'], 'ka' => ['title' => 'საფერავი']]));

    useLocale('de');

    expect($article->title)->toBe('Saperavi')
        ->and($article->resolveTranslation('title')->locale)->toBe('en');

    useContext('admin');

    expect($article->title)->toBe('საფერავი')
        ->and($article->resolveTranslation('title')->locale)->toBe('ka')
        ->and($class::whereTranslation('title', '=', 'საფერავი', fallback: true)->count())->toBe(1)
        ->and($class::pluckTranslation('title', fallback: true)->all())->toBe([$article->getKey() => 'საფერავი']);
})->with('storages')->with('localization drivers');

it('validates locales and sorts by the registry\'s display order', function (string $class, string $locales, string $contexts): void {
    useLocalizationDrivers($locales, $contexts);

    $article = article($class, ['fr' => ['title' => 'Saperavi FR'], 'de' => ['title' => 'Saperavi DE'], 'en' => ['title' => 'Saperavi']]);

    expect(reload($article)->getTranslatedLocales())->toBe(['en', 'de', 'fr'])
        ->and(fn () => $article->setTranslation('title', 'xx', 'Saperavi'))->toThrow(LocaleNotFoundException::class)
        ->and(fn () => $article->getTranslation('title', 'xx'))->toThrow(LocaleNotFoundException::class);
})->with('storages')->with('localization drivers');

it('validates payloads against the registry or a context', function (string $locales, string $contexts): void {
    useLocalizationDrivers($locales, $contexts);

    $payload = ['translations' => ['en' => ['title' => 'Saperavi'], 'fr' => ['title' => 'Saperavi FR']]];

    expect(Validator::make($payload, ['translations' => [new Translations(JsonArticle::class)]])->passes())->toBeTrue()
        ->and(Validator::make($payload, ['translations' => [new Translations(JsonArticle::class, 'admin')]])->errors()->first())
        ->toBe('The translations field contains an unsupported locale [fr].');
})->with('localization drivers');

it('reads locales and contexts once per request, not per model', function (string $locales, string $contexts): void {
    useLocalizationDrivers($locales, $contexts);

    foreach (range(1, 20) as $i) {
        article(JsonArticle::class, ['en' => ['title' => "Wine {$i}"], 'ka' => ['title' => "ღვინო {$i}"]]);
    }

    // A new request: the registries are loaded on first use.
    test()->configureLocalization([]);

    $read = fn () => JsonArticle::all()->each(function (JsonArticle $article): void {
        useContext('admin');
        useLocale('de');
        $article->title;
        $article->getTranslation('title', 'ka');
        $article->getAllTranslations();
    });

    // The articles, plus Localization loading what it stores once: the
    // locales (one query), the contexts and their locales (two).
    $loads = ($locales === 'database' ? 1 : 0) + ($contexts === 'database' ? 2 : 0);

    expect(countQueries($read))->toBe(1 + $loads)
        ->and(countQueries($read))->toBe(1);
})->with('localization drivers');

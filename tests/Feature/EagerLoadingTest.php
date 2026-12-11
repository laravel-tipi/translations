<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\LazyLoadingViolationException;
use Tipi\Translations\Tests\Fixtures\Models\JsonArticle;
use Tipi\Translations\Tests\Fixtures\Models\SharedArticle;
use Tipi\Translations\Tests\Fixtures\Models\StatefulJsonArticle;
use Tipi\Translations\Tests\Fixtures\Models\StatefulSharedArticle;
use Tipi\Translations\Tests\Fixtures\Models\StatefulTableArticle;
use Tipi\Translations\Tests\Fixtures\Models\TableArticle;
use Tipi\Translations\Tests\Fixtures\Models\UntimedSharedArticle;

dataset('row storages', [
    'table' => TableArticle::class,
    'shared' => SharedArticle::class,
]);

afterEach(function (): void {
    Model::preventLazyLoading(false);
    Model::automaticallyEagerLoadRelationships(false);
});

function seedArticles(string $class, int $count): void
{
    for ($i = 1; $i <= $count; $i++) {
        article($class, [
            'en' => ['title' => "Wine {$i}", 'body' => 'Red'],
            'ka' => ['title' => "ღვინო {$i}"],
        ]);
    }
}

/**
 * Queries to load every article and read all of its translations, with
 * and without fallback.
 */
function readEverything(Closure $load): int
{
    return countQueries(function () use ($load): void {
        foreach ($load() as $article) {
            useLocale('ka');
            $article->title;
            $article->body;
            useLocale('de');
            $article->title;
            $article->getAllTranslations();
            $article->toArray();
        }
    });
}

it('reads row-stored translations in a constant number of queries when eager loaded', function (string $class, bool $scope): void {
    $load = fn () => $scope ? $class::withTranslations()->get() : $class::with('dimensionalValues')->get();

    seedArticles($class, 5);
    $few = readEverything($load);

    seedArticles($class, 45);
    // Rows of other models in the shared table are not loaded.
    seedArticles(UntimedSharedArticle::class, 20);
    $many = readEverything($load);

    expect($few)->toBe(2)->and($many)->toBe(2);
})->with(['table' => TableArticle::class, 'shared' => SharedArticle::class])->with(['with()' => false, 'withTranslations()' => true]);

it('reads JSON translations with the model query only', function (): void {
    seedArticles(JsonArticle::class, 50);

    expect(readEverything(fn () => JsonArticle::withTranslations()->get()))->toBe(1);
});

it('loads row-stored translations once per model when not eager loaded', function (string $class): void {
    seedArticles($class, 5);

    expect(readEverything(fn () => $class::all()))->toBe(6);
})->with('row storages');

it('works with automatic eager loading', function (string $class): void {
    seedArticles($class, 5);

    Model::automaticallyEagerLoadRelationships();

    expect(readEverything(fn () => $class::all()))->toBe(2);
})->with('row storages');

it('reports lazy loading when Eloquent prevents it', function (string $class): void {
    seedArticles($class, 2);

    Model::preventLazyLoading();

    $class::all()->first()->title;
})->throws(LazyLoadingViolationException::class)->with('row storages');

it('reads without queries after saving', function (string $class): void {
    $article = article($class, ['en' => ['title' => 'Saperavi']]);

    $article->setTranslation('title', 'ka', 'საფერავი')->forgetTranslation('title', 'en')->save();

    expect(countQueries(fn () => [$article->title, $article->getAllTranslations()]))->toBe(0)
        ->and($article->getAllTranslations())->toBe(['ka' => ['title' => 'საფერავი']]);
})->with('storages');

it('writes a new model and its translations in a bounded number of queries', function (string $class, int $expected): void {
    $queries = countQueries(fn () => article($class, [
        'en' => ['title' => 'Saperavi', 'body' => 'Red'],
        'ka' => ['title' => 'საფერავი', 'body' => 'წითელი'],
        'de' => ['title' => 'Saperawi'],
    ]));

    expect($queries)->toBe($expected);
})->with([
    // One insert.
    'json' => [JsonArticle::class, 1],
    // The model, one upsert per set of changed attributes ("title, body"
    // for en and ka, "title" for de), and a reload of the loaded rows.
    'table' => [TableArticle::class, 4],
    // The model, one upsert of every value, and a reload of the loaded rows.
    'shared' => [SharedArticle::class, 3],
]);

it('updates an existing model in a bounded number of queries', function (string $class, int $expected): void {
    $article = article($class, ['en' => ['title' => 'Saperavi'], 'ka' => ['title' => 'საფერავი']]);
    $article = $class === JsonArticle::class ? reload($article) : $class::with('dimensionalValues')->find($article->getKey());

    $this->travel(1)->minute();

    $queries = countQueries(fn () => $article->setTranslation('title', 'ka', 'ახალი')->setTranslation('title', 'de', 'Saperawi')->save());

    // Every storage locks the model's row once.
    expect($queries)->toBe($expected + sqliteWriteLock());
})->with([
    // Locked read of the column, then the update.
    'json' => [JsonArticle::class, 2],
    // Touch updated_at, lock the row (the update may have matched none),
    // one upsert for both locales, reload the rows.
    'table' => [TableArticle::class, 4],
    'shared' => [SharedArticle::class, 4],
]);

it('deletes a model and its rows in a bounded number of queries', function (string $class, int $expected): void {
    $article = reload(article($class, ['en' => ['title' => 'Saperavi'], 'ka' => ['title' => 'საფერავი']]));

    expect(countQueries(fn () => $article->delete()))->toBe($expected + ($class === JsonArticle::class ? 0 : sqliteWriteLock()));
})->with([
    'json' => [JsonArticle::class, 1],
    // Lock the row, delete the translation rows, delete the row.
    'table' => [TableArticle::class, 3],
    'shared' => [SharedArticle::class, 3],
]);

it('locks the model once while saving translations and their states', function (string $class, int $expected): void {
    $article = $class::with(['translationStates', ...($class === StatefulJsonArticle::class ? [] : ['dimensionalValues'])])
        ->findOrFail(article($class, ['en' => ['title' => 'Saperavi']])->getKey());

    $this->travel(1)->minute();

    $queries = countQueries(fn () => $article->fillTranslations([
        'en' => ['title' => 'Saperavi 2020'],
        'ka' => ['title' => 'საფერავი'],
        'de' => ['title' => 'Saperawi'],
    ])->save());

    expect($queries)->toBe($expected + sqliteWriteLock())
        ->and(reload($article)->getTranslationState('de'))->not->toBeNull();
})->with([
    // Locked read of the columns, the update, one insert per new state.
    'json' => [StatefulJsonArticle::class, 4],
    // Touch updated_at, lock the row, one upsert, reload the rows, one
    // insert per new state: the states reuse the row lock of the save.
    'table' => [StatefulTableArticle::class, 6],
    'shared' => [StatefulSharedArticle::class, 6],
]);

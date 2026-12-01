<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Tipi\Localization\LocaleContexts;
use Tipi\Translations\Contracts\TranslatableModel;
use Tipi\Translations\Tests\Fixtures\Models\JsonArticle;
use Tipi\Translations\Tests\Fixtures\Models\SharedArticle;
use Tipi\Translations\Tests\Fixtures\Models\TableArticle;
use Tipi\Translations\Tests\Fixtures\Models\UntimedJsonArticle;
use Tipi\Translations\Tests\Fixtures\Models\UntimedSharedArticle;
use Tipi\Translations\Tests\Fixtures\Models\UntimedTableArticle;
use Tipi\Translations\Tests\TestCase;

pest()->extend(TestCase::class)->in('Feature', 'Benchmarks');

/*
 | Every behavior that does not depend on the storage runs against all three.
 */
dataset('storages', [
    'json' => JsonArticle::class,
    'table' => TableArticle::class,
    'shared' => SharedArticle::class,
]);

/*
 | Model lifecycle behavior must not depend on timestamps either.
 */
dataset('models', [
    'json' => JsonArticle::class,
    'table' => TableArticle::class,
    'json without timestamps' => UntimedJsonArticle::class,
    'table without timestamps' => UntimedTableArticle::class,
    'shared' => SharedArticle::class,
    'shared without timestamps' => UntimedSharedArticle::class,
]);

/**
 * Create and save a model with translations.
 *
 * @template T of Model&TranslatableModel
 *
 * @param  class-string<T>  $class
 * @param  array<string, array<string, mixed>>  $translations
 * @param  array<string, mixed>  $attributes
 * @return T
 */
function article(string $class, array $translations = [], array $attributes = []): Model
{
    /** @var T $article */
    $article = new $class($attributes);
    $article->fillTranslations($translations)->save();

    return $article;
}

/**
 * A fresh copy, with nothing loaded.
 *
 * @template T of Model
 *
 * @param  T  $model
 * @return T
 */
function reload(Model $model): Model
{
    return $model->newQuery()->findOrFail($model->getKey());
}

function useLocale(string $code): void
{
    app()->setLocale($code);
}

function useContext(string $name): void
{
    app(LocaleContexts::class)->setCurrent($name);
}

/**
 * The number of queries the callback runs.
 */
function countQueries(Closure $callback): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();

    try {
        $callback();
    } finally {
        DB::disableQueryLog();
    }

    return count(DB::getQueryLog());
}

/**
 * Statements a row lock adds on the test engine beyond the locking read:
 * SQLite has no row locks, so the package takes the database's write lock
 * first with a write that matches no row.
 */
function sqliteWriteLock(): int
{
    return TestCase::databaseDriver() === 'sqlite' ? 1 : 0;
}

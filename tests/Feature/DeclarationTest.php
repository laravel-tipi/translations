<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Tipi\ContentDimensions\Attributes\Dimensional;
use Tipi\ContentDimensions\Exceptions\InvalidDimensionalModelException;
use Tipi\Translations\Attributes\Translatable;
use Tipi\Translations\Concerns\HasJsonTranslations;
use Tipi\Translations\Contracts\TranslatableModel;
use Tipi\Translations\Exceptions\InvalidTranslatableModelException;
use Tipi\Translations\Tests\Fixtures\Models\OrphanArticle;
use Tipi\Translations\Tests\Fixtures\Models\StatefulTableArticle;
use Tipi\Translations\Tests\Fixtures\Models\UndeclaredArticle;

it('lists the declared attributes in declaration order', function (string $class): void {
    $article = new $class;

    expect($article)->toBeInstanceOf(TranslatableModel::class)
        ->and($article->getTranslatableAttributes())->toBe(['title', 'body'])
        ->and($article->isTranslatableAttribute('title'))->toBeTrue()
        ->and($article->isTranslatableAttribute('slug'))->toBeFalse();
})->with('storages');

it('inherits the declaration from a parent model', function (): void {
    expect((new StatefulTableArticle)->getTranslatableAttributes())->toBe(['title', 'body']);
});

it('leaves other attributes to Eloquent', function (string $class): void {
    $article = article($class, ['en' => ['title' => 'Title']], ['slug' => 'saperavi']);

    expect(reload($article)->slug)->toBe('saperavi');
})->with('storages');

it('requires a declaration', function (): void {
    (new UndeclaredArticle)->getTranslatableAttributes();
})->throws(InvalidDimensionalModelException::class, 'does not declare any dimensional attributes');

it('rejects invalid declarations', function (Closure $model, string $message): void {
    expect(fn () => $model()->getTranslatableAttributes())->toThrow(InvalidDimensionalModelException::class, $message);
})->with([
    'empty' => [fn () => new #[Translatable([])] class extends Model implements TranslatableModel
    {
        use HasJsonTranslations;
    }, 'must be a non-empty list'],
    'duplicate' => [fn () => new #[Translatable(['title', 'title'])] class extends Model implements TranslatableModel
    {
        use HasJsonTranslations;
    }, 'lists an attribute twice'],
    'json path' => [fn () => new #[Translatable(['title->en'])] class extends Model implements TranslatableModel
    {
        use HasJsonTranslations;
    }, 'non-empty column names'],
    'not a string' => [fn () => new #[Translatable([1])] class extends Model implements TranslatableModel
    {
        use HasJsonTranslations;
    }, 'non-empty column names'],
    'the locale declared twice' => [fn () => new #[Translatable(['title']), Dimensional('locale', ['body'])] class extends Model implements TranslatableModel
    {
        use HasJsonTranslations;
    }, 'dimension [locale] is declared twice'],
]);

it('declares the locale dimension of content-dimensions', function (): void {
    $model = new #[Dimensional('locale', ['title'])] class extends Model implements TranslatableModel
    {
        use HasJsonTranslations;
    };

    expect($model->getTranslatableAttributes())->toBe(['title'])
        ->and($model->getModelDimensions()->dimensionsOf('title'))->toBe(['locale'])
        ->and(new Translatable(['title']))->toBeInstanceOf(Dimensional::class);
});

it('requires the translation model for table storage', function (): void {
    (new OrphanArticle)->dimensionalValues();
})->throws(InvalidTranslatableModelException::class, 'OrphanArticleTranslation] does not exist');

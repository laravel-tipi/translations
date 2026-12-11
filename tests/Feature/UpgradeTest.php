<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tipi\Translations\Tests\Fixtures\Models\JsonArticle;
use Tipi\Translations\Tests\Fixtures\Models\SharedArticle;
use Tipi\Translations\Tests\Fixtures\Models\TableArticle;
use Tipi\Translations\Tests\Fixtures\Models\TableArticleTranslation;

/*
 | translations:upgrade converts what 0.4 stored, in place: JSON keys and
 | table coordinates get the "locale:" prefix, and the rows of 0.4's shared
 | table are copied into content-dimensions' shared table. Running it
 | again changes nothing.
 */

function storedTitle(int $id): ?string
{
    return DB::table('json_articles')->where('id', $id)->value('title');
}

describe('JSON storage', function (): void {
    it('prefixes the keys of every translatable column', function (): void {
        DB::table('json_articles')->insert([
            ['id' => 1, 'title' => '{"en":"Saperavi","ka":"საფერავი"}', 'body' => '{"en":"Red"}'],
            ['id' => 2, 'title' => '{"locale:en":"Mtsvane"}', 'body' => null],
            ['id' => 3, 'title' => null, 'body' => '{}'],
        ]);

        $this->artisan('translations:upgrade', ['--model' => [JsonArticle::class], '--dry-run' => true])
            ->expectsOutputToContain('1 rows would be converted')
            ->assertSuccessful();

        expect(json_decode((string) storedTitle(1), true))->toBe(['en' => 'Saperavi', 'ka' => 'საფერავი']);

        $this->artisan('translations:upgrade', ['--model' => [JsonArticle::class], '--chunk' => 1])
            ->expectsOutputToContain('1 rows converted')
            ->assertSuccessful();

        expect(json_decode((string) storedTitle(1), true))->toBe(['locale:en' => 'Saperavi', 'locale:ka' => 'საფერავი'])
            ->and(JsonArticle::query()->findOrFail(1)->getAllTranslations())->toBe(['en' => ['title' => 'Saperavi', 'body' => 'Red'], 'ka' => ['title' => 'საფერავი']])
            ->and(JsonArticle::query()->findOrFail(2)->getTranslation('title', 'en'))->toBe('Mtsvane')
            ->and(JsonArticle::whereTranslation('title', '=', 'საფერავი', 'ka')->pluck('id')->all())->toBe([1]);

        $this->artisan('translations:upgrade', ['--model' => [JsonArticle::class]])
            ->expectsOutputToContain('0 rows converted')
            ->assertSuccessful();
    });

    it('leaves columns it cannot convert, and fails', function (): void {
        DB::table('json_articles')->insert([
            ['id' => 1, 'title' => '{"en":"Saperavi","locale:en":"Saperavi 2020"}'],
            ['id' => 2, 'title' => '{"en":"Mtsvane"}'],
        ]);

        $this->artisan('translations:upgrade', ['--model' => [JsonArticle::class]])
            ->expectsOutputToContain('[1] title could not be converted')
            ->assertFailed();

        expect(json_decode((string) storedTitle(1), true))->toBe(['en' => 'Saperavi', 'locale:en' => 'Saperavi 2020'])
            ->and(json_decode((string) storedTitle(2), true))->toBe(['locale:en' => 'Mtsvane']);
    });
});

describe('table storage', function (): void {
    it('prefixes the coordinate column', function (): void {
        DB::table('table_articles')->insert(['id' => 1]);
        DB::table('table_article_translations')->insert([
            ['table_article_id' => 1, 'coordinate' => 'en', 'title' => 'Saperavi'],
            ['table_article_id' => 1, 'coordinate' => 'ka', 'title' => 'საფერავი'],
        ]);

        $this->artisan('translations:upgrade', ['--model' => [TableArticle::class], '--dry-run' => true])
            ->expectsOutputToContain('2 rows of [table_article_translations] would be converted')
            ->assertSuccessful();

        $this->artisan('translations:upgrade', ['--model' => [TableArticle::class]])
            ->expectsOutputToContain('2 rows of [table_article_translations] converted')
            ->assertSuccessful();

        expect(TableArticleTranslation::query()->orderBy('coordinate')->pluck('coordinate')->all())->toBe(['locale:en', 'locale:ka'])
            ->and(TableArticle::query()->findOrFail(1)->getAllTranslations())->toBe(['en' => ['title' => 'Saperavi'], 'ka' => ['title' => 'საფერავი']]);

        $this->artisan('translations:upgrade', ['--model' => [TableArticle::class]])
            ->expectsOutputToContain('0 rows of [table_article_translations] converted')
            ->assertSuccessful();
    });

    it('asks for the column to be renamed first', function (): void {
        Schema::table('table_article_translations', fn ($table) => $table->renameColumn('coordinate', 'locale_code'));

        $this->artisan('translations:upgrade', ['--model' => [TableArticle::class]])
            ->expectsOutputToContain('Rename its "locale_code" column to "coordinate"')
            ->assertFailed();
    });
});

describe('shared storage', function (): void {
    beforeEach(function (): void {
        (require __DIR__.'/../Fixtures/Legacy/translations_0_4_shared_table.php')();

        DB::table('shared_articles')->insert([['id' => 1], ['id' => 2]]);
        DB::table('translations')->insert([
            ['translatable_type' => SharedArticle::class, 'translatable_id' => 1, 'locale_code' => 'en', 'attribute' => 'title', 'value' => '"Saperavi"'],
            ['translatable_type' => SharedArticle::class, 'translatable_id' => 1, 'locale_code' => 'ka', 'attribute' => 'title', 'value' => '"საფერავი"'],
            ['translatable_type' => SharedArticle::class, 'translatable_id' => 2, 'locale_code' => 'en', 'attribute' => 'body', 'value' => '42'],
        ]);
    });

    it('copies the rows of 0.4\'s table into content-dimensions\' table', function (): void {
        $this->artisan('translations:upgrade', ['--dry-run' => true])
            ->expectsOutputToContain('3 rows would be copied to [dimensional_values]')
            ->assertSuccessful();

        expect(DB::table('dimensional_values')->count())->toBe(0);

        $this->artisan('translations:upgrade', ['--model' => [SharedArticle::class], '--chunk' => 2])
            ->expectsOutputToContain('shared storage')
            ->expectsOutputToContain('3 rows copied to [dimensional_values]')
            ->assertSuccessful();

        expect(SharedArticle::query()->findOrFail(1)->getAllTranslations())->toBe(['en' => ['title' => 'Saperavi'], 'ka' => ['title' => 'საფერავი']])
            ->and(SharedArticle::query()->findOrFail(2)->getTranslation('body', 'en'))->toBe(42)
            ->and(SharedArticle::whereTranslation('title', '=', 'საფერავი', 'ka')->pluck('id')->all())->toBe([1])
            ->and(Schema::hasTable('translations'))->toBeTrue();

        $this->artisan('translations:upgrade')
            ->expectsOutputToContain('0 rows copied')
            ->assertSuccessful();

        expect(DB::table('dimensional_values')->count())->toBe(3);
    });

    it('copies only the rows not copied yet', function (): void {
        DB::table('dimensional_values')->insert(['owner_type' => SharedArticle::class, 'owner_id' => 1, 'coordinate' => 'locale:en', 'attribute' => 'title', 'value' => '"Saperavi 2020"']);

        $this->artisan('translations:upgrade')
            ->expectsOutputToContain('2 rows copied')
            ->assertSuccessful();

        expect(SharedArticle::query()->findOrFail(1)->getTranslation('title', 'en'))->toBe('Saperavi 2020');
    });

    it('needs content-dimensions\' table', function (): void {
        Schema::drop('dimensional_values');

        $this->artisan('translations:upgrade')
            ->expectsOutputToContain('[dimensional_values] does not exist')
            ->assertFailed();
    });
});

it('rejects classes that are not translatable models', function (): void {
    $this->artisan('translations:upgrade', ['--model' => [stdClass::class]])
        ->expectsOutputToContain('is not a translatable model')
        ->assertFailed();
});

it('does nothing without models or a 0.4 shared table', function (): void {
    $this->artisan('translations:upgrade')
        ->expectsOutputToContain('Name models with JSON or table storage with --model')
        ->assertSuccessful();
});

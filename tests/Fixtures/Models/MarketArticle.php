<?php

declare(strict_types=1);

namespace Tipi\Translations\Tests\Fixtures\Models;

use Illuminate\Database\Eloquent\Model;
use Tipi\ContentDimensions\Attributes\Dimensional;
use Tipi\Translations\Attributes\Translatable;
use Tipi\Translations\Concerns\HasJsonTranslations;
use Tipi\Translations\Concerns\HasTranslationStates;
use Tipi\Translations\Contracts\TranslatableModel;

/**
 * The title varies by locale, the bottle name by locale and market
 * (Fixtures\Dimensions\MarketDimension, registered by the tests that use
 * the model).
 */
#[Translatable(['title', 'bottle_name'])]
#[Dimensional('market', ['bottle_name'])]
class MarketArticle extends Model implements TranslatableModel
{
    use HasJsonTranslations;
    use HasTranslationStates;

    protected $table = 'market_articles';

    protected $guarded = [];
}

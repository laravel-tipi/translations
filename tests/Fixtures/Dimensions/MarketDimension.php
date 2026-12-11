<?php

declare(strict_types=1);

namespace Tipi\Translations\Tests\Fixtures\Dimensions;

use Closure;
use Tipi\ContentDimensions\Contracts\Dimension;

/**
 * A second dimension for attributes that vary by locale and market: every
 * market falls back to "default".
 */
final class MarketDimension implements Dimension
{
    public string $current = 'default';

    public function key(): string
    {
        return 'market';
    }

    public function current(): string
    {
        return $this->current;
    }

    public function fallbacks(string $value): array
    {
        return $value === 'default' ? [] : ['default'];
    }

    public function within(string $value, Closure $callback): mixed
    {
        $previous = $this->current;
        $this->current = $value;

        try {
            return $callback();
        } finally {
            $this->current = $previous;
        }
    }

    public function allowsImplicitWrites(): bool
    {
        return true;
    }
}

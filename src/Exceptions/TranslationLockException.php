<?php

declare(strict_types=1);

namespace Tipi\Translations\Exceptions;

use Throwable;
use Tipi\ContentDimensions\Exceptions\DimensionalLockException;

/**
 * lockTranslationsForUpdate() cannot give its guarantee, so it refused to
 * read and to call the callback.
 *
 * On SQLite, a surrounding transaction that read before another
 * connection committed keeps reading its older snapshot and cannot take
 * the write lock any more (WAL mode), or waits on a reader that waits on
 * it (rollback journal). The surrounding transaction must be rolled back
 * and retried; IMMEDIATE transactions ('transaction_mode' => 'IMMEDIATE')
 * avoid it, because they take the write lock when they begin.
 *
 * It is content-dimensions' DimensionalLockException, so handlers of
 * either catch it.
 */
final class TranslationLockException extends DimensionalLockException implements TranslationException
{
    public function __construct(string $model, mixed $key, ?Throwable $previous = null)
    {
        parent::__construct($model, $key, $previous);

        // Not worded like a database error: Laravel would take it for one
        // and skip rolling back the savepoint.
        $this->message = sprintf(
            'Translations of model [%s]%s cannot be locked: the surrounding SQLite transaction reads a snapshot that another connection has changed since, '
            .'so the callback would decide from stale values. Roll back and retry the surrounding transaction, or use IMMEDIATE transactions.',
            $model,
            is_int($key) || is_string($key) ? " with key [{$key}]" : '',
        );
    }
}

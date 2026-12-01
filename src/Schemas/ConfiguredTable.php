<?php

declare(strict_types=1);

namespace Tipi\Translations\Schemas;

use Illuminate\Database\Eloquent\Model;
use Tipi\DbSchema\TableMetadata;
use Tipi\Translations\Config\SharedTableConfig;
use Tipi\Translations\Config\StatesConfig;

/**
 * The table and connection of a configured model, for the package's
 * schemas: the table the package reads and writes is the one it declares.
 *
 * @internal
 */
final class ConfiguredTable
{
    public static function shared(): TableMetadata
    {
        return self::of(resolve(SharedTableConfig::class)->model);
    }

    public static function states(): TableMetadata
    {
        return self::of(resolve(StatesConfig::class)->model);
    }

    /**
     * @param  class-string<Model>  $model
     */
    private static function of(string $model): TableMetadata
    {
        $instance = new $model;

        return new TableMetadata(
            table: $instance->getTable(),
            connection: $instance->getConnectionName(),
            model: $model,
        );
    }
}

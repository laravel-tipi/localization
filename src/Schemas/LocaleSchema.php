<?php

declare(strict_types=1);

namespace Tipi\Localization\Schemas;

use Tipi\DbSchema\TableMetadata;
use Tipi\Localization\Config\DatabaseConfig;

/**
 * The package's locales table: the configured locale model's table and
 * connection. Registered when the "database" locales driver is used.
 */
final class LocaleSchema extends LocaleColumns
{
    public static function tableMetadata(): TableMetadata
    {
        $model = resolve(DatabaseConfig::class)->localeModel;
        $locale = new $model;

        return new TableMetadata(
            table: $locale->getTable(),
            connection: $locale->getConnectionName(),
            model: $model,
        );
    }
}

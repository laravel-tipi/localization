<?php

declare(strict_types=1);

namespace Tipi\Localization\Schemas;

use Tipi\DbSchema\TableMetadata;
use Tipi\Localization\Config\DatabaseConfig;

/**
 * The package's locale contexts table: the configured context model's
 * table and connection. Registered when the "database" contexts driver is
 * used.
 */
final class LocaleContextSchema extends LocaleContextColumns
{
    public static function tableMetadata(): TableMetadata
    {
        $model = resolve(DatabaseConfig::class)->contextModel;
        $context = new $model;

        return new TableMetadata(
            table: $context->getTable(),
            connection: $context->getConnectionName(),
            model: $model,
        );
    }
}

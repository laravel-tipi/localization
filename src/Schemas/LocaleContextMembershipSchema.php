<?php

declare(strict_types=1);

namespace Tipi\Localization\Schemas;

use Tipi\DbSchema\TableMetadata;
use Tipi\Localization\Config\DatabaseConfig;

/**
 * The package's context membership table: the context model's
 * membershipTable(), on the context model's connection. Registered with
 * LocaleContextSchema.
 */
final class LocaleContextMembershipSchema extends LocaleContextMembershipColumns
{
    public static function tableMetadata(): TableMetadata
    {
        $model = resolve(DatabaseConfig::class)->contextModel;
        $context = new $model;

        return new TableMetadata(
            table: $context->membershipTable(),
            connection: $context->getConnectionName(),
        );
    }
}

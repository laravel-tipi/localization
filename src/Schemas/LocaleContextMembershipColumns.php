<?php

declare(strict_types=1);

namespace Tipi\Localization\Schemas;

use Tipi\DbSchema\Attributes\Column;
use Tipi\DbSchema\Attributes\ForeignKey;
use Tipi\DbSchema\Attributes\Index;
use Tipi\DbSchema\Attributes\PrimaryKey;
use Tipi\DbSchema\Schema;

/**
 * The (context, locale) pairs of contexts that list their locales. Rows
 * are deleted with their context. The locale is not a foreign key: the
 * locales may come from configuration or another connection.
 */
#[PrimaryKey(columns: ['context', 'locale'])]
abstract class LocaleContextMembershipColumns extends Schema
{
    #[Column(length: 64)]
    #[ForeignKey(on: LocaleContextSchema::class, references: 'name', onDelete: 'cascade')]
    public string $context;

    #[Column(length: 16)]
    #[Index]
    public string $locale;
}

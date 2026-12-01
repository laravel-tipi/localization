<?php

declare(strict_types=1);

namespace Tipi\Localization\Schemas;

use Tipi\DbSchema\Attributes\Column;
use Tipi\DbSchema\Attributes\PrimaryKey;
use Tipi\DbSchema\Schema;

/**
 * The locale contexts table's structure, for the package's
 * LocaleContextSchema and for applications that declare the table
 * themselves.
 */
#[PrimaryKey(columns: ['name'])]
abstract class LocaleContextColumns extends Schema
{
    #[Column(length: 64)]
    public string $name;

    #[Column]
    public bool $all_locales = false;

    #[Column(length: 16)]
    public ?string $default_locale;
}

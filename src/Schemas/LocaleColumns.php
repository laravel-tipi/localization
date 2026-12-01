<?php

declare(strict_types=1);

namespace Tipi\Localization\Schemas;

use Tipi\DbSchema\Attributes\Check;
use Tipi\DbSchema\Attributes\Column;
use Tipi\DbSchema\Attributes\Index;
use Tipi\DbSchema\Attributes\PrimaryKey;
use Tipi\DbSchema\Attributes\Unique;
use Tipi\DbSchema\Schema;
use Tipi\Support\Enums\TextDirection;

/**
 * The locales table's structure, for the package's LocaleSchema and for
 * applications that declare the table themselves.
 *
 * The database enforces the registry's structural rules on every engine:
 * at most one default locale (a conditional unique index), valid text
 * directions (ENUM on MySQL, a CHECK constraint elsewhere) and
 * non-negative positions (a CHECK constraint).
 *
 * A conditional unique index needs an explicit name, and attribute
 * arguments cannot follow the configured table, so its name names the
 * package instead of a table: it is correct for any table name. (MySQL
 * names the invisible marker column after it.)
 */
#[PrimaryKey(columns: ['code'])]
#[Unique(columns: 'is_default', where: ['is_default' => true], name: 'tipi_localization_one_default')]
abstract class LocaleColumns extends Schema
{
    #[Column(length: 16)]
    public string $code;

    #[Column(length: 255)]
    public string $name;

    #[Column(length: 255)]
    public string $native_name;

    #[Column(length: 3)]
    public ?string $native_abbreviation;

    #[Column(length: 2)]
    public ?string $country_code;

    #[Column]
    public TextDirection $text_direction = TextDirection::Ltr;

    #[Column(type: 'integer')]
    #[Check('position >= 0')]
    #[Index]
    public int $position = 0;

    #[Column]
    #[Index]
    public bool $is_active = false;

    #[Column]
    public bool $is_default = false;
}

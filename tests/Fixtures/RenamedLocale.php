<?php

declare(strict_types=1);

namespace Tipi\Localization\Tests\Fixtures;

use Tipi\Localization\Models\Locale;

/**
 * A locale model with its own table on the default connection.
 */
final class RenamedLocale extends Locale
{
    protected $table = 'languages';
}

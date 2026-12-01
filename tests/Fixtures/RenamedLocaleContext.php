<?php

declare(strict_types=1);

namespace Tipi\Localization\Tests\Fixtures;

use Tipi\Localization\Models\LocaleContext;

/**
 * A context model with its own tables on another connection.
 */
final class RenamedLocaleContext extends LocaleContext
{
    protected $connection = 'secondary';

    protected $table = 'language_contexts';

    public function membershipTable(): string
    {
        return 'language_context_members';
    }
}

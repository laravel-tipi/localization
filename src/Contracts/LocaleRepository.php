<?php

declare(strict_types=1);

namespace Tipi\Localization\Contracts;

use Illuminate\Support\Collection;
use Tipi\Support\Locale;

/**
 * Internal: the registry (Localization::locales()) and the contexts
 * (Localization::contexts()) are the public API. The provider picks the
 * implementation from the configured driver; replacing it is not
 * supported, because the management actions, schemas and caches are
 * built for the two drivers.
 *
 * @internal
 */
interface LocaleRepository
{
    /**
     * Every locale, active or not, keyed by code in display order.
     *
     * @return Collection<string, Locale>
     */
    public function all(): Collection;
}

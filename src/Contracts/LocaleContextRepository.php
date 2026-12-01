<?php

declare(strict_types=1);

namespace Tipi\Localization\Contracts;

use Illuminate\Support\Collection;
use Tipi\Localization\Contexts\LocaleContextDefinition;

/**
 * Internal: the registry (Localization::locales()) and the contexts
 * (Localization::contexts()) are the public API. The provider picks the
 * implementation from the configured driver; replacing it is not
 * supported, because the management actions, schemas and caches are
 * built for the two drivers.
 *
 * @internal
 */
interface LocaleContextRepository
{
    /**
     * Every context definition keyed by name. Always contains the
     * default context.
     *
     * @return Collection<string, LocaleContextDefinition>
     */
    public function all(): Collection;
}

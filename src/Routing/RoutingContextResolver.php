<?php

declare(strict_types=1);

namespace Tipi\Localization\Routing;

use Closure;
use Illuminate\Http\Request;

/**
 * Decides which locale context localized routes use for a request. Without
 * a resolver, or when it returns null, they use the default context
 * (tipi.localization.contexts.default).
 *
 *     Localization::resolveRoutingContextUsing(
 *         fn (Request $request): ?string => $request->getHost() === 'ru.example.com' ? 'russia' : null,
 *     );
 *
 * The resolver runs at most once per request or job, the first time the
 * routing context is needed, so it may depend on request state set by
 * middleware that runs earlier or on its own lookups.
 *
 * @internal Use Localization::resolveRoutingContextUsing().
 */
final class RoutingContextResolver
{
    /** @var (Closure(Request): ?string)|null */
    private ?Closure $resolver = null;

    /**
     * @param  (Closure(Request): ?string)|null  $resolver
     */
    public function using(?Closure $resolver): void
    {
        $this->resolver = $resolver;
    }

    public function resolve(Request $request): ?string
    {
        return $this->resolver === null ? null : ($this->resolver)($request);
    }
}

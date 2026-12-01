<?php

declare(strict_types=1);

namespace Tipi\Localization\Config;

use Tipi\Localization\Concerns\ValidatesConfiguration;
use Tipi\Localization\Exceptions\InvalidLocalizationConfigurationException;

/**
 * Localized routing (tipi.localization.routing).
 */
final readonly class RoutingConfig
{
    use ValidatesConfiguration;

    private const array KEYS = ['hide_default_locale', 'negotiate_root_locale', 'root_route', 'switch'];

    /**
     * @param  bool  $hideDefaultLocale  Serve the default context's default locale without a prefix.
     * @param  bool  $negotiateRootLocale  Redirect unprefixed requests to the root route to the visitor's locale.
     * @param  string  $rootRoute  The logical name of the localized home route.
     */
    private function __construct(
        public bool $hideDefaultLocale,
        public bool $negotiateRootLocale,
        public string $rootRoute,
        public SwitchRouteConfig $switch,
    ) {}

    /**
     * @param  array<array-key, mixed>  $config
     *
     * @throws InvalidLocalizationConfigurationException
     */
    public static function fromArray(array $config): self
    {
        self::assertKnownKeys($config, 'routing', self::KEYS);

        return new self(
            hideDefaultLocale: self::boolValue($config['hide_default_locale'] ?? null, 'routing.hide_default_locale'),
            negotiateRootLocale: self::boolValue($config['negotiate_root_locale'] ?? null, 'routing.negotiate_root_locale'),
            rootRoute: self::nonEmptyString($config['root_route'] ?? null, 'routing.root_route'),
            switch: SwitchRouteConfig::fromArray(self::arrayValue($config['switch'] ?? null, 'routing.switch')),
        );
    }
}

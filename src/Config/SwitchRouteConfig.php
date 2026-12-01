<?php

declare(strict_types=1);

namespace Tipi\Localization\Config;

use Tipi\Localization\Concerns\ValidatesConfiguration;
use Tipi\Localization\Exceptions\InvalidLocalizationConfigurationException;

/**
 * The locale switch route (tipi.localization.routing.switch).
 */
final readonly class SwitchRouteConfig
{
    use ValidatesConfiguration;

    private const array KEYS = ['enabled', 'uri', 'name', 'middleware'];

    /**
     * @param  string  $uri  Contains the {locale} parameter.
     * @param  list<string>  $middleware
     */
    private function __construct(
        public bool $enabled,
        public string $uri,
        public string $name,
        public array $middleware,
    ) {}

    /**
     * @param  array<array-key, mixed>  $config
     *
     * @throws InvalidLocalizationConfigurationException
     */
    public static function fromArray(array $config): self
    {
        self::assertKnownKeys($config, 'routing.switch', self::KEYS);

        $uri = self::nonEmptyString($config['uri'] ?? null, 'routing.switch.uri');

        if (! str_contains($uri, '{locale}')) {
            throw InvalidLocalizationConfigurationException::invalid('routing.switch.uri', 'a URI containing the {locale} parameter', $uri);
        }

        $middleware = self::listValue($config['middleware'] ?? null, 'routing.switch.middleware');

        foreach ($middleware as $index => $entry) {
            self::nonEmptyString($entry, "routing.switch.middleware.{$index}");
        }

        /** @var list<string> $middleware */
        return new self(
            enabled: self::boolValue($config['enabled'] ?? null, 'routing.switch.enabled'),
            uri: $uri,
            name: self::nonEmptyString($config['name'] ?? null, 'routing.switch.name'),
            middleware: $middleware,
        );
    }
}

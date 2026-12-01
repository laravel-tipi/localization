<?php

declare(strict_types=1);

namespace Tipi\Localization\Config;

use Tipi\Localization\Concerns\ValidatesConfiguration;
use Tipi\Localization\Exceptions\InvalidLocalizationConfigurationException;

/**
 * The package configuration (tipi.localization), validated as a whole
 * when it is first resolved. Each group is also bound in the container,
 * so services depend on the group they use.
 */
final readonly class LocalizationConfig
{
    use ValidatesConfiguration;

    private const array KEYS = ['locales', 'contexts', 'routing', 'preference', 'database'];

    private function __construct(
        public LocalesConfig $locales,
        public ContextsConfig $contexts,
        public RoutingConfig $routing,
        public PreferenceConfig $preference,
        public DatabaseConfig $database,
    ) {}

    /**
     * @param  array<array-key, mixed>  $config
     *
     * @throws InvalidLocalizationConfigurationException
     */
    public static function fromArray(array $config): self
    {
        self::assertKnownKeys($config, '', self::KEYS);

        return new self(
            locales: LocalesConfig::fromArray(self::arrayValue($config['locales'] ?? null, 'locales')),
            contexts: ContextsConfig::fromArray(self::arrayValue($config['contexts'] ?? null, 'contexts')),
            routing: RoutingConfig::fromArray(self::arrayValue($config['routing'] ?? null, 'routing')),
            preference: PreferenceConfig::fromArray(self::arrayValue($config['preference'] ?? null, 'preference')),
            database: DatabaseConfig::fromArray(self::arrayValue($config['database'] ?? null, 'database')),
        );
    }
}

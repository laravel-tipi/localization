<?php

declare(strict_types=1);

namespace Tipi\Localization\Config;

use Tipi\Localization\Concerns\ValidatesConfiguration;
use Tipi\Localization\Enums\StorageDriver;
use Tipi\Localization\Exceptions\InvalidLocalizationConfigurationException;

/**
 * Locale contexts (tipi.localization.contexts).
 *
 * The definitions are checked for structure: a map of name => array with
 * "locales" ("*" or a list of strings) and "default" (a string or null).
 * Context names and the context invariants are domain rules, enforced by
 * LocaleContextValidator when a context is resolved or stored.
 *
 * @phpstan-type ContextDefinition array{locales: list<string>|null, default: ?string}
 */
final readonly class ContextsConfig
{
    use ValidatesConfiguration;

    private const array KEYS = ['driver', 'default', 'definitions'];

    private const array DEFINITION_KEYS = ['locales', 'default'];

    /**
     * @param  string  $default  The context of localized routes, console commands and queued jobs.
     * @param  array<string, ContextDefinition>  $definitions  Declared contexts; locales null means every active locale.
     */
    private function __construct(
        public StorageDriver $driver,
        public string $default,
        public array $definitions,
    ) {}

    /**
     * @param  array<array-key, mixed>  $config
     *
     * @throws InvalidLocalizationConfigurationException
     */
    public static function fromArray(array $config): self
    {
        self::assertKnownKeys($config, 'contexts', self::KEYS);

        $definitions = [];

        foreach (self::arrayValue($config['definitions'] ?? null, 'contexts.definitions') as $name => $definition) {
            $key = "contexts.definitions.{$name}";

            if (! is_string($name)) {
                throw InvalidLocalizationConfigurationException::invalid('contexts.definitions', 'a map of context name => definition', $config['definitions']);
            }

            $definition = self::arrayValue($definition, $key);
            self::assertKnownKeys($definition, $key, self::DEFINITION_KEYS);

            $definitions[$name] = [
                'locales' => self::locales($definition['locales'] ?? '*', "{$key}.locales"),
                'default' => self::nullableNonEmptyString($definition['default'] ?? null, "{$key}.default"),
            ];
        }

        return new self(
            driver: self::enumValue($config['driver'] ?? null, 'contexts.driver', StorageDriver::class),
            default: self::nonEmptyString($config['default'] ?? null, 'contexts.default'),
            definitions: $definitions,
        );
    }

    /**
     * @return list<string>|null
     *
     * @throws InvalidLocalizationConfigurationException
     */
    private static function locales(mixed $locales, string $key): ?array
    {
        if ($locales === '*') {
            return null;
        }

        if (! is_array($locales) || ! array_is_list($locales) || array_filter($locales, is_string(...)) !== $locales) {
            throw InvalidLocalizationConfigurationException::invalid($key, '"*" or a list of locale codes', $locales);
        }

        /** @var list<string> $locales */
        return $locales;
    }
}

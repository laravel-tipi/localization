<?php

declare(strict_types=1);

namespace Tipi\Localization\Config;

use Tipi\Localization\Concerns\ValidatesConfiguration;
use Tipi\Localization\Enums\StorageDriver;
use Tipi\Localization\Exceptions\InvalidLocalizationConfigurationException;

/**
 * Where the global locale registry is read from (tipi.localization.locales).
 *
 * The definitions are checked for structure only. Their values (locale
 * codes, names, country codes, the default being one of them) are domain
 * rules, enforced by the config locale repository when it builds the
 * registry.
 */
final readonly class LocalesConfig
{
    use ValidatesConfiguration;

    private const array KEYS = ['driver', 'default', 'definitions'];

    private const array DEFINITION_KEYS = ['code', 'name', 'native_name', 'native_abbreviation', 'country_code', 'text_direction'];

    /**
     * @param  ?string  $default  The global default locale ("config" driver only).
     * @param  list<array<string, mixed>>  $definitions  The configured locales ("config" driver only), in display order.
     */
    private function __construct(
        public StorageDriver $driver,
        public ?string $default,
        public array $definitions,
    ) {}

    /**
     * @param  array<array-key, mixed>  $config
     *
     * @throws InvalidLocalizationConfigurationException
     */
    public static function fromArray(array $config): self
    {
        self::assertKnownKeys($config, 'locales', self::KEYS);

        $driver = self::enumValue($config['driver'] ?? null, 'locales.driver', StorageDriver::class);

        if ($driver === StorageDriver::Database) {
            return new self($driver, null, []);
        }

        $definitions = self::listValue($config['definitions'] ?? null, 'locales.definitions');

        foreach ($definitions as $index => $definition) {
            $key = "locales.definitions.{$index}";

            self::assertKnownKeys(self::arrayValue($definition, $key), $key, self::DEFINITION_KEYS);
        }

        /** @var list<array<string, mixed>> $definitions */
        return new self(
            driver: $driver,
            default: self::nonEmptyString($config['default'] ?? null, 'locales.default'),
            definitions: $definitions,
        );
    }

    /**
     * The configured locale codes, as written ("config" driver only).
     *
     * @return list<string>
     */
    public function codes(): array
    {
        return array_values(array_filter(
            array_column($this->definitions, 'code'),
            is_string(...),
        ));
    }
}

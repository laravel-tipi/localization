<?php

declare(strict_types=1);

namespace Tipi\Localization\Config;

use Tipi\Localization\Concerns\ValidatesConfiguration;
use Tipi\Localization\Exceptions\InvalidLocalizationConfigurationException;

/**
 * The remembered locale preference (tipi.localization.preference).
 */
final readonly class PreferenceConfig
{
    use ValidatesConfiguration;

    private const array KEYS = ['cookie', 'minutes'];

    /**
     * @param  string  $cookie  Cookie name prefix; one cookie per context ("{cookie}_{context}").
     * @param  int  $minutes  Cookie lifetime.
     */
    private function __construct(
        public string $cookie,
        public int $minutes,
    ) {}

    /**
     * @param  array<array-key, mixed>  $config
     *
     * @throws InvalidLocalizationConfigurationException
     */
    public static function fromArray(array $config): self
    {
        self::assertKnownKeys($config, 'preference', self::KEYS);

        return new self(
            cookie: self::nonEmptyString($config['cookie'] ?? null, 'preference.cookie'),
            minutes: self::positiveInt($config['minutes'] ?? null, 'preference.minutes'),
        );
    }
}

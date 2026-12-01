<?php

declare(strict_types=1);

namespace Tipi\Localization\Repositories;

use Illuminate\Support\Collection;
use Tipi\Localization\Config\LocalesConfig;
use Tipi\Localization\Contracts\LocaleRepository;
use Tipi\Localization\Data\LocaleDataValidation;
use Tipi\Localization\Exceptions\InvalidLocaleDataException;
use Tipi\Localization\Exceptions\InvalidLocalizationConfigurationException;
use Tipi\Support\Enums\TextDirection;
use Tipi\Support\Locale;

/**
 * Reads the configured locales (tipi.localization.locales). Every one is
 * active. They are validated with the rules the management actions use,
 * and reported with their configuration key.
 *
 * @internal
 */
final readonly class ConfigLocaleRepository implements LocaleRepository
{
    public function __construct(
        private LocalesConfig $config,
    ) {}

    /**
     * @throws InvalidLocalizationConfigurationException
     */
    public function all(): Collection
    {
        if ($this->config->definitions === []) {
            throw InvalidLocalizationConfigurationException::rejected(
                'locales.definitions',
                'the "config" locales driver needs at least one locale.',
            );
        }

        $locales = new Collection;

        foreach ($this->config->definitions as $index => $definition) {
            $locale = $this->locale($definition, "locales.definitions.{$index}");

            if ($locales->has($locale->code)) {
                throw InvalidLocalizationConfigurationException::rejected(
                    "locales.definitions.{$index}",
                    "locale [{$locale->code}] is defined more than once.",
                );
            }

            $locales->put($locale->code, $locale);
        }

        if (! $locales->has($this->config->default)) {
            throw InvalidLocalizationConfigurationException::rejected(
                'locales.default',
                "[{$this->config->default}] is not one of the configured locales.",
            );
        }

        return $locales;
    }

    /**
     * @param  array<string, mixed>  $definition
     *
     * @throws InvalidLocalizationConfigurationException
     */
    private function locale(array $definition, string $key): Locale
    {
        try {
            $code = LocaleDataValidation::requiredString($definition, 'code');
            $name = LocaleDataValidation::requiredString($definition, 'name');
            $nativeName = LocaleDataValidation::requiredString($definition, 'native_name');
            $abbreviation = LocaleDataValidation::optionalString($definition, 'native_abbreviation');
            $country = LocaleDataValidation::optionalString($definition, 'country_code');

            LocaleDataValidation::code($code);
            LocaleDataValidation::metadata($name, $nativeName, $abbreviation, $country);

            return new Locale(
                code: $code,
                name: $name,
                nativeName: $nativeName,
                nativeAbbreviation: $abbreviation,
                countryCode: $country,
                textDirection: LocaleDataValidation::direction($definition['text_direction'] ?? TextDirection::Ltr),
                active: true,
                default: $code === $this->config->default,
            );
        } catch (InvalidLocaleDataException $exception) {
            throw InvalidLocalizationConfigurationException::rejected($key, $exception->getMessage(), $exception);
        }
    }
}

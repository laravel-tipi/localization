<?php

declare(strict_types=1);

use Tipi\Localization\Config\ContextsConfig;
use Tipi\Localization\Config\DatabaseConfig;
use Tipi\Localization\Config\LocalesConfig;
use Tipi\Localization\Config\LocalizationConfig;
use Tipi\Localization\Config\PreferenceConfig;
use Tipi\Localization\Config\RoutingConfig;
use Tipi\Localization\Config\SwitchRouteConfig;
use Tipi\Localization\Exceptions\InvalidLocalizationConfigurationException;
use Tipi\Localization\Facades\Localization;

it('binds every group to the instance the root configuration owns', function () {
    $config = resolve(LocalizationConfig::class);

    expect(resolve(LocalizationConfig::class))->toBe($config)
        ->and(resolve(LocalesConfig::class))->toBe($config->locales)
        ->and(resolve(ContextsConfig::class))->toBe($config->contexts)
        ->and(resolve(RoutingConfig::class))->toBe($config->routing)
        ->and(resolve(SwitchRouteConfig::class))->toBe($config->routing->switch)
        ->and(resolve(PreferenceConfig::class))->toBe($config->preference)
        ->and(resolve(DatabaseConfig::class))->toBe($config->database);
});

it('reports a malformed root configuration', function () {
    $this->configureLocalization([]);
    config()->set('tipi.localization', 'en');

    resolve(LocalizationConfig::class);
})->throws(InvalidLocalizationConfigurationException::class, 'Invalid configuration [tipi.localization]: expected an array, string given.');

it('validates the configured locales with the locale rules, naming the key', function (array $config, string $message) {
    $this->configureLocalization($config);

    expect(fn () => Localization::locales()->all())->toThrow(InvalidLocalizationConfigurationException::class, $message);
})->with([
    'no locales' => [['locales.definitions' => []], '[tipi.localization.locales.definitions]: the "config" locales driver needs at least one locale.'],
    'malformed code' => [['locales.definitions.1.code' => 'en_US'], '[tipi.localization.locales.definitions.1]: [code] must be a valid locale code'],
    'missing name' => [['locales.definitions.1' => ['code' => 'ka', 'native_name' => 'ქართული']], '[tipi.localization.locales.definitions.1]: [name] is required'],
    'blank name' => [['locales.definitions.1.name' => ' '], '[tipi.localization.locales.definitions.1]: [name] must be between 1 and 255 characters.'],
    'long abbreviation' => [['locales.definitions.1.native_abbreviation' => 'GEOR'], '[native_abbreviation] must be between 1 and 3 characters.'],
    'lowercase country' => [['locales.definitions.1.country_code' => 'ge'], '[country_code] must be two uppercase letters'],
    'unknown direction' => [['locales.definitions.1.text_direction' => 'ttb'], '[text_direction] must be "ltr" or "rtl".'],
    'duplicate code' => [['locales.definitions.1.code' => 'en'], '[tipi.localization.locales.definitions.1]: locale [en] is defined more than once.'],
    'unknown default' => [['locales.default' => 'fr'], '[tipi.localization.locales.default]: [fr] is not one of the configured locales.'],
]);

it('validates configured context names', function (array $config, string $message) {
    $this->configureLocalization($config);

    expect(fn () => Localization::contexts()->names())->toThrow(InvalidLocalizationConfigurationException::class, $message);
})->with([
    'definition' => [['contexts.definitions' => ['Admin Panel' => []]], '[tipi.localization.contexts.definitions.Admin Panel]: [Admin Panel] is not a valid context name'],
    'default context' => [['contexts.default' => 'Site'], '[tipi.localization.contexts.default]: [Site] is not a valid context name'],
    'numeric default context' => [['contexts.default' => '123'], '[tipi.localization.contexts.default]: [123] is not a valid context name'],
]);

it('defines the default context when it is not configured', function () {
    $this->configureLocalization(['contexts.default' => 'site', 'contexts.definitions' => ['admin' => ['locales' => ['en']]]]);

    expect(Localization::contexts()->names())->toBe(['admin', 'site'])
        ->and(Localization::context('site')->includesAllLocales())->toBeTrue();
});

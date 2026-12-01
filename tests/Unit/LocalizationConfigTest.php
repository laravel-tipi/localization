<?php

declare(strict_types=1);

use Tipi\Localization\Config\ContextsConfig;
use Tipi\Localization\Config\DatabaseConfig;
use Tipi\Localization\Config\LocalesConfig;
use Tipi\Localization\Config\LocalizationConfig;
use Tipi\Localization\Config\PreferenceConfig;
use Tipi\Localization\Config\RoutingConfig;
use Tipi\Localization\Config\SwitchRouteConfig;
use Tipi\Localization\Enums\StorageDriver;
use Tipi\Localization\Exceptions\InvalidLocalizationConfigurationException;
use Tipi\Localization\Models\Locale;
use Tipi\Localization\Models\LocaleContext;

/**
 * The published configuration file, with dotted overrides.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function packageConfig(array $overrides = []): array
{
    $config = require __DIR__.'/../../config/tipi/localization.php';

    foreach ($overrides as $key => $value) {
        $value === '__unset__' ? data_forget($config, $key) : data_set($config, $key, $value);
    }

    return $config;
}

it('reads the published configuration file', function () {
    $config = LocalizationConfig::fromArray(packageConfig());

    expect($config->locales)
        ->driver->toBe(StorageDriver::Config)
        ->default->toBe('en')
        ->definitions->toHaveCount(1)
        ->and($config->locales->codes())->toBe(['en'])
        ->and($config->contexts)
        ->driver->toBe(StorageDriver::Config)
        ->default->toBe('web')
        ->definitions->toBe(['web' => ['locales' => null, 'default' => null]])
        ->and($config->routing)
        ->hideDefaultLocale->toBeTrue()
        ->negotiateRootLocale->toBeFalse()
        ->rootRoute->toBe('home')
        ->and($config->routing->switch)
        ->enabled->toBeTrue()
        ->uri->toBe('locale/{locale}')
        ->name->toBe('localization.switch')
        ->middleware->toBe(['web'])
        ->and($config->preference)
        ->cookie->toBe('locale')
        ->minutes->toBe(525600)
        ->and($config->database)
        ->registerSchemas->toBeTrue()
        ->localeModel->toBe(Locale::class)
        ->contextModel->toBe(LocaleContext::class);
});

it('normalizes context definitions', function () {
    $config = LocalizationConfig::fromArray(packageConfig([
        'contexts.definitions' => ['web' => [], 'admin' => ['locales' => ['en', 'ka'], 'default' => 'ka']],
    ]));

    expect($config->contexts->definitions)->toBe([
        'web' => ['locales' => null, 'default' => null],
        'admin' => ['locales' => ['en', 'ka'], 'default' => 'ka'],
    ]);
});

it('ignores the configured locales with the database driver', function () {
    $config = LocalizationConfig::fromArray(packageConfig([
        'locales.driver' => 'database',
        'locales.definitions' => 'leftover',
        'locales.default' => null,
    ]));

    expect($config->locales)
        ->driver->toBe(StorageDriver::Database)
        ->default->toBeNull()
        ->definitions->toBe([]);
});

it('rejects invalid values instead of casting them', function (array $overrides, string $message) {
    expect(fn () => LocalizationConfig::fromArray(packageConfig($overrides)))
        ->toThrow(InvalidLocalizationConfigurationException::class, $message);
})->with([
    'missing group' => [['routing' => '__unset__'], '[tipi.localization.routing]: expected an array, null given'],
    'group of the wrong type' => [['preference' => 'locale'], '[tipi.localization.preference]: expected an array, string given'],
    'misspelled driver' => [['locales.driver' => 'databse'], '[tipi.localization.locales.driver]: expected one of "config", "database", string given'],
    'driver of the wrong type' => [['contexts.driver' => 1], '[tipi.localization.contexts.driver]: expected one of "config", "database", int given'],
    'definitions not a list' => [['locales.definitions' => ['en' => ['code' => 'en']]], '[tipi.localization.locales.definitions]: expected a list'],
    'definition not an array' => [['locales.definitions' => ['en']], '[tipi.localization.locales.definitions.0]: expected an array, string given'],
    'unknown definition key' => [['locales.definitions.0.direction' => 'rtl'], 'Unknown configuration key [tipi.localization.locales.definitions.0.direction]'],
    'missing default locale' => [['locales.default' => null], '[tipi.localization.locales.default]: expected a non-empty string, null given'],
    'context locales not a list' => [['contexts.definitions.web.locales' => 'en'], '[tipi.localization.contexts.definitions.web.locales]: expected "*" or a list of locale codes'],
    'context locale not a string' => [['contexts.definitions.web.locales' => ['en', 1]], '[tipi.localization.contexts.definitions.web.locales]: expected "*" or a list of locale codes'],
    'context default not a string' => [['contexts.definitions.web.default' => 1], '[tipi.localization.contexts.definitions.web.default]: expected a non-empty string, int given'],
    'numeric context name' => [['contexts.definitions' => [['locales' => '*']]], '[tipi.localization.contexts.definitions]: expected a map of context name => definition'],
    'empty default context' => [['contexts.default' => ''], '[tipi.localization.contexts.default]: expected a non-empty string, string given'],
    'boolean as string' => [['routing.hide_default_locale' => 'true'], '[tipi.localization.routing.hide_default_locale]: expected a boolean, string given'],
    'boolean as integer' => [['routing.switch.enabled' => 1], '[tipi.localization.routing.switch.enabled]: expected a boolean, int given'],
    'switch uri without parameter' => [['routing.switch.uri' => 'locale'], '[tipi.localization.routing.switch.uri]: expected a URI containing the {locale} parameter'],
    'middleware not a list' => [['routing.switch.middleware' => 'web'], '[tipi.localization.routing.switch.middleware]: expected a list, string given'],
    'empty middleware' => [['routing.switch.middleware' => ['web', '']], '[tipi.localization.routing.switch.middleware.1]: expected a non-empty string'],
    'minutes as string' => [['preference.minutes' => '60'], '[tipi.localization.preference.minutes]: expected a positive integer, string given'],
    'zero minutes' => [['preference.minutes' => 0], '[tipi.localization.preference.minutes]: expected a positive integer, int given'],
    'model not extending the package model' => [['database.models.locale' => stdClass::class], '[tipi.localization.database.models.locale]: expected a class extending ['.Locale::class.']'],
    'missing model' => [['database.models.context' => 'App\Models\Missing'], '[tipi.localization.database.models.context]: expected a class extending'],
    'registration switch as string' => [['database.register_schemas' => 'yes'], '[tipi.localization.database.register_schemas]: expected a boolean, string given'],
]);

it('rejects unknown keys, naming the allowed ones', function (string $key, string $message) {
    expect(fn () => LocalizationConfig::fromArray(packageConfig([$key => true])))
        ->toThrow(InvalidLocalizationConfigurationException::class, $message);
})->with([
    'removed flat option' => ['locales_driver', 'Unknown configuration key [tipi.localization.locales_driver], expected one of: locales, contexts, routing, preference, database.'],
    'removed policies group' => ['policies', 'Unknown configuration key [tipi.localization.policies]'],
    'typo in a group' => ['routing.hide_default', 'Unknown configuration key [tipi.localization.routing.hide_default], expected one of: hide_default_locale, negotiate_root_locale, root_route, switch.'],
    'typo in a nested group' => ['routing.switch.enable', 'Unknown configuration key [tipi.localization.routing.switch.enable]'],
    'unknown model' => ['database.models.translation', 'Unknown configuration key [tipi.localization.database.models.translation], expected one of: locale, context.'],
    'unknown context option' => ['contexts.definitions.web.label', 'Unknown configuration key [tipi.localization.contexts.definitions.web.label]'],
]);

it('builds immutable objects only through fromArray()', function (string $class) {
    $reflection = new ReflectionClass($class);

    expect($reflection->isFinal())->toBeTrue()
        ->and($reflection->isReadOnly())->toBeTrue()
        ->and($reflection->getConstructor()?->isPrivate())->toBeTrue()
        ->and($reflection->getMethod('fromArray')->isStatic())->toBeTrue();
})->with([
    LocalizationConfig::class, LocalesConfig::class, ContextsConfig::class, RoutingConfig::class,
    SwitchRouteConfig::class, PreferenceConfig::class, DatabaseConfig::class,
]);

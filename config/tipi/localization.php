<?php

declare(strict_types=1);

use Tipi\Localization\Models\Locale;
use Tipi\Localization\Models\LocaleContext;

/*
|--------------------------------------------------------------------------
| Tipi Localization
|--------------------------------------------------------------------------
|
| Published to config/tipi/localization.php and read under the
| "tipi.localization" key. Every group below may be overridden partially:
| keys left out keep the package defaults. Lists ("definitions",
| "middleware") are replaced as a whole, never merged.
|
*/

return [

    /*
    |--------------------------------------------------------------------------
    | Locales
    |--------------------------------------------------------------------------
    |
    | "driver" is where the global locale registry is read from:
    |
    | - "config": the "definitions" below; every one is active and
    |   "default" names the global default locale.
    | - "database": the locales table, managed at runtime with the package
    |   actions. "default" and "definitions" are not used.
    |
    | "code" uses the package's locale-code format: "en", "en-US", "en-001",
    | "zh-Hans" or "zh-Hans-CN" (at most 12 characters). "native_abbreviation"
    | (max 3 characters) and "country_code" (two uppercase letters) are
    | optional. "text_direction" is "ltr" (default) or "rtl". The list order
    | is the display order.
    |
    */

    'locales' => [
        'driver' => 'config',

        'default' => 'en',

        'definitions' => [
            [
                'code' => 'en',
                'name' => 'English',
                'native_name' => 'English',
                'native_abbreviation' => 'EN',
                'country_code' => 'GB',
                'text_direction' => 'ltr',
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Locale Contexts
    |--------------------------------------------------------------------------
    |
    | A context is the subset of active locales available to one interface
    | of the application (the public site, an admin panel, ...), with its
    | own default and its own remembered preference.
    |
    | "driver" is "config" or "database", independently of the locales
    | driver. With "config", "definitions" is the complete list. With
    | "database", "definitions" declares the contexts your code depends on:
    | they always exist and cannot be deleted, and use the definition below
    | until they are edited. Other contexts live in the database only.
    |
    | "locales" is "*" (every active locale) or a list of codes. "default"
    | is optional; without it the context follows the global default
    | locale, which must then be one of its locales.
    |
    | "default" (of this group) names the context used by console commands,
    | queued jobs and localized routes (unless a routing context resolver
    | chooses another per request: Localization::resolveRoutingContextUsing()).
    | It always exists (with every active locale unless it is defined
    | below).
    |
    */

    'contexts' => [
        'driver' => 'config',

        'default' => 'web',

        'definitions' => [
            'web' => [
                'locales' => '*',
            ],

            // 'admin' => [
            //     'locales' => ['en', 'ka'],
            //     'default' => 'en',
            // ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Localized Routing
    |--------------------------------------------------------------------------
    |
    | "hide_default_locale": the default context's default locale is served
    | without a prefix (/wines, /ka/wines) and GET requests to the prefixed
    | form (/en/wines) are permanently redirected.
    |
    | "negotiate_root_locale": a request to "root_route" without a locale
    | prefix is redirected to the visitor's remembered or browser locale.
    | Only that route is negotiated.
    |
    | "switch": GET {uri}?redirect=/path&context=name records an explicit
    | locale choice and redirects to a same-site path. Localization::switchUrl()
    | and Localization::switcher() use it. The "web" middleware group is
    | required for the preference cookie to be written.
    |
    */

    'routing' => [
        'hide_default_locale' => true,

        'negotiate_root_locale' => false,

        'root_route' => 'home',

        'switch' => [
            'enabled' => true,
            'uri' => 'locale/{locale}',
            'name' => 'localization.switch',
            'middleware' => ['web'],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Remembered Preference
    |--------------------------------------------------------------------------
    |
    | Explicit choices are stored in one cookie per context, named
    | "{cookie}_{context}" (for example "locale_web"). Visiting a localized
    | URL never changes it. The lifetime is in minutes.
    |
    */

    'preference' => [
        'cookie' => 'locale',
        'minutes' => 60 * 24 * 365,
    ],

    /*
    |--------------------------------------------------------------------------
    | Database Storage
    |--------------------------------------------------------------------------
    |
    | Used by the "database" drivers. Custom models must extend the package
    | models; their table names and connections are the tables and
    | connections the package reads, writes and declares.
    |
    | "register_schemas": the package registers the schemas of the tables
    | its configured drivers use with laravel-tipi/db-schema, so
    | "php artisan schema:generate" creates them. Disable it when the
    | application declares those tables with schemas of its own.
    |
    */

    'database' => [
        'register_schemas' => true,

        'models' => [
            'locale' => Locale::class,
            'context' => LocaleContext::class,
        ],
    ],
];

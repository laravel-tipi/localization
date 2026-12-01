<?php

declare(strict_types=1);

use Tipi\Localization\Models\Locale;
use Tipi\Localization\Tests\Support\TemporaryApplication;

/*
 | A real Laravel application, run in separate processes: its own
 | config/tipi/localization.php overriding single options of nested groups,
 | "php artisan config:cache", "schema:generate" and "migrate", and HTTP
 | requests that must not load anything of DB Schema.
 */

/** A partial configuration: every group leaves options to the package defaults. */
const PARTIAL_CONFIGURATION = [
    'locales' => [
        'definitions' => [
            ['code' => 'en', 'name' => 'English', 'native_name' => 'English'],
            ['code' => 'ka', 'name' => 'Georgian', 'native_name' => 'ქართული'],
        ],
    ],
    'routing' => ['switch' => ['middleware' => []]],
    'preference' => ['minutes' => 60],
];

const MERGED_CONFIGURATION = [
    'locales.driver' => 'config',
    'locales.definitions' => ['en', 'ka'],
    'contexts.default' => 'web',
    'routing.hide_default_locale' => true,
    'routing.switch.uri' => 'locale/{locale}',
    'routing.switch.middleware' => [],
    'preference.cookie' => 'locale',
    'preference.minutes' => 60,
    'database.register_schemas' => true,
    'database.models.locale' => Locale::class,
];

it('merges partial nested overrides with the package defaults, also from the cached configuration', function () {
    $app = TemporaryApplication::create(PARTIAL_CONFIGURATION);

    $uncached = $app->probe('/ka');

    [$status, $output] = $app->artisan('config:cache');
    expect($status)->toBe(0, $output)
        ->and("{$app->path}/bootstrap/cache/config.php")->toBeFile();

    $cached = $app->probe('/ka');

    expect($uncached['cached'])->toBeFalse()
        ->and($cached['cached'])->toBeTrue()
        ->and($uncached['config'])->toBe(MERGED_CONFIGURATION)
        ->and($cached['config'])->toBe(MERGED_CONFIGURATION)
        ->and($cached['body'])->toBe('home ka');

    // The cached file is what the application reads: editing the source no longer matters.
    file_put_contents("{$app->path}/config/tipi/localization.php", '<?php return ["locales" => ["driver" => "unknown"]];');

    expect($app->probe('/ka')['config'])->toBe(MERGED_CONFIGURATION);

    [$status] = $app->artisan('config:clear');
    $broken = $app->probe('/ka');

    expect($status)->toBe(0)
        ->and($broken['status'])->toBe(500)
        ->and($broken['error'])->toBe('Invalid configuration [tipi.localization.locales.driver]: expected one of "config", "database", string given.');
});

it('serves config-driver requests without a database and without DB Schema', function () {
    $app = TemporaryApplication::create(PARTIAL_CONFIGURATION);

    $response = $app->probe('/locale/ka?redirect=/ka');

    expect($response['status'])->toBe(302)
        ->and($response['connections'])->toBe([])
        ->and($response['registry_resolved'])->toBeFalse()
        ->and($response['schema_classes'])->toBe([]);
});

it('creates the tables with schema:generate and migrate, then serves requests without DB Schema', function () {
    $app = TemporaryApplication::create([
        'locales' => ['driver' => 'database'],
        'contexts' => ['driver' => 'database'],
        'routing' => ['switch' => ['middleware' => []]],
    ]);

    foreach ([['schema:generate'], ['migrate', '--force'], ['schema:status']] as $command) {
        [$status, $output] = $app->artisan(...$command);
        expect($status)->toBe(0, $output);
    }

    $database = new PDO("sqlite:{$app->path}/database/database.sqlite");
    $database->exec("INSERT INTO locales (code, name, native_name, position, is_active, is_default) VALUES ('en', 'English', 'English', 0, 1, 1), ('ka', 'Georgian', 'Georgian', 1, 1, 0)");

    $response = $app->probe('/ka');

    expect($response['body'])->toBe('home ka')
        ->and($response['connections'])->toBe(['sqlite'])
        ->and($response['registry_resolved'])->toBeFalse()
        ->and($response['schema_classes'])->toBe([]);

    // Only the tables of the database drivers, from one generated migration.
    expect(glob("{$app->path}/database/migrations/*.php"))->toHaveCount(1)
        ->and($database->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT IN ('migrations', 'sqlite_sequence') ORDER BY name")->fetchAll(PDO::FETCH_COLUMN))
        ->toBe(['locale_context_locales', 'locale_contexts', 'locales']);
});

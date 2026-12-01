<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tipi\DbSchema\SchemaRegistry;
use Tipi\Localization\Schemas\LocaleContextMembershipSchema;
use Tipi\Localization\Schemas\LocaleContextSchema;
use Tipi\Localization\Schemas\LocaleSchema;
use Tipi\Localization\Tests\Fixtures\RenamedLocale;
use Tipi\Localization\Tests\Fixtures\RenamedLocaleContext;
use Tipi\Localization\Tests\Fixtures\SecondaryLocale;
use Tipi\Localization\Tests\TestCase;

/*
 | The package tables as an application gets them: DB Schema generates the
 | migrations from the registered schemas (schema:generate), Laravel runs
 | and rolls them back, and schema:status compares the live database with
 | the declarations.
 */

const LOCALIZATION_TABLES = ['locales', 'locale_contexts', 'locale_context_locales'];

/**
 * @param  array<string, mixed>  $config
 */
function generateAndMigrate(array $config): string
{
    $directory = TestCase::temporaryDirectory();

    test()->useDatabase();
    test()->useSchemaDirectory($directory);
    test()->configureLocalization($config, createTables: false);

    test()->artisan('schema:generate', ['--no-interaction' => true])->assertSuccessful();
    test()->artisan('migrate', ['--path' => "{$directory}/migrations", '--realpath' => true, '--force' => true])->assertSuccessful();

    return $directory;
}

/**
 * @return list<string>
 */
function existingTables(string $connection = 'testing'): array
{
    return array_values(array_filter(
        [...LOCALIZATION_TABLES, 'languages', 'language_contexts', 'language_context_members'],
        fn (string $table): bool => Schema::connection($connection)->hasTable($table),
    ));
}

it('registers only the schemas of the "database" drivers', function (string $locales, string $contexts, bool $register, array $expected) {
    $this->useSchemaDirectory(TestCase::temporaryDirectory());
    $this->configureLocalization([
        'locales.driver' => $locales,
        'contexts.driver' => $contexts,
        'database.register_schemas' => $register,
    ], createTables: false);

    expect(resolve(SchemaRegistry::class)->classes())->toBe($expected);
})->with([
    'config locales, config contexts' => ['config', 'config', true, []],
    'database locales, config contexts' => ['database', 'config', true, [LocaleSchema::class]],
    'config locales, database contexts' => ['config', 'database', true, [LocaleContextMembershipSchema::class, LocaleContextSchema::class]],
    'database locales, database contexts' => ['database', 'database', true, [LocaleContextMembershipSchema::class, LocaleContextSchema::class, LocaleSchema::class]],
    'registration disabled' => ['database', 'database', false, []],
]);

it('generates, runs and rolls back the tables of the configured drivers', function (string $locales, string $contexts, array $tables) {
    $directory = generateAndMigrate(['locales.driver' => $locales, 'contexts.driver' => $contexts]);

    expect(existingTables())->toBe($tables);

    $this->artisan('schema:status')->assertExitCode(0);
    $this->artisan('schema:diff', ['--check' => true])->assertExitCode(0);

    $this->artisan('migrate:rollback', ['--path' => "{$directory}/migrations", '--realpath' => true, '--force' => true])->assertSuccessful();

    expect(existingTables())->toBe([]);
})->with([
    'database locales, config contexts' => ['database', 'config', ['locales']],
    'config locales, database contexts' => ['config', 'database', ['locale_contexts', 'locale_context_locales']],
    'database locales, database contexts' => ['database', 'database', LOCALIZATION_TABLES],
]);

it('generates nothing more once the tables are generated', function () {
    generateAndMigrate(['locales.driver' => 'database', 'contexts.driver' => 'database']);

    $this->artisan('schema:generate', ['--no-interaction' => true, '--dry-run' => true])
        ->expectsOutputToContain('Nothing to generate')
        ->assertSuccessful();
});

it('detects drift from the declarations', function (Closure $drift) {
    generateAndMigrate(['locales.driver' => 'database', 'contexts.driver' => 'database']);

    $drift();

    $this->artisan('schema:status')->assertExitCode(1);
})->with([
    'dropped index' => fn () => Schema::table('locales', fn ($table) => $table->dropIndex('locales_position_index')),
    'added column' => fn () => Schema::table('locale_contexts', fn ($table) => $table->string('label')->nullable()),
]);

it('follows custom models, table names and connections', function () {
    generateAndMigrate([
        'locales.driver' => 'database',
        'contexts.driver' => 'database',
        'database.models.locale' => SecondaryLocale::class,
        'database.models.context' => RenamedLocaleContext::class,
    ]);

    expect(existingTables('secondary'))->toBe(['languages', 'language_contexts', 'language_context_members'])
        ->and(existingTables())->toBe([])
        ->and(array_column(Schema::connection('secondary')->getIndexes('languages'), 'name'))->toContain('tipi_localization_one_default', 'languages_position_index');

    $this->artisan('schema:status')->assertExitCode(0);

    $secondary = DB::connection('secondary');
    $secondary->table('languages')->insert(['code' => 'en', 'name' => 'English', 'native_name' => 'English', 'is_default' => true]);
    $secondary->table('language_contexts')->insert(['name' => 'shop']);
    $secondary->table('language_context_members')->insert(['context' => 'shop', 'locale' => 'en']);

    expect(fn () => $secondary->table('languages')->insert(['code' => 'ka', 'name' => 'Georgian', 'native_name' => 'Georgian', 'is_default' => true]))
        ->toThrow(QueryException::class)
        ->and(fn () => $secondary->table('language_context_members')->insert(['context' => 'missing', 'locale' => 'en']))
        ->toThrow(QueryException::class);

    $secondary->table('language_contexts')->delete();

    expect($secondary->table('language_context_members')->count())->toBe(0);
});

it('never drops a table without an explicit decision', function (array $change, array $tables) {
    $directory = generateAndMigrate(['locales.driver' => 'database', 'contexts.driver' => 'database']);
    DB::table('locales')->insert(['code' => 'en', 'name' => 'English', 'native_name' => 'English', 'is_default' => true]);
    DB::table('locale_contexts')->insert(['name' => 'shop']);
    $snapshots = File::allFiles("{$directory}/schemas");

    $this->configureLocalization($change, createTables: false);

    foreach ([['--dry-run' => true], []] as $options) {
        $status = Artisan::call('schema:generate', ['--no-interaction' => true, ...$options]);
        $output = (string) preg_replace('/\s+/', ' ', Artisan::output());

        expect($status)->toBe(1);

        foreach ($tables as $table) {
            expect($output)->toContain("Table [{$table}] is no longer declared by any schema class. Dropping it deletes all its rows: pass --resolve={$table}=drop.");
        }
    }

    expect(File::files("{$directory}/migrations"))->toHaveCount(1)
        ->and(File::allFiles("{$directory}/schemas"))->toEqual($snapshots)
        ->and(existingTables())->toBe(LOCALIZATION_TABLES)
        ->and(DB::table('locales')->count())->toBe(1)
        ->and(DB::table('locale_contexts')->count())->toBe(1);
})->with([
    'locales driver changed to config' => [['locales.driver' => 'config'], ['locales']],
    'contexts driver changed to config' => [['contexts.driver' => 'config'], ['locale_contexts', 'locale_context_locales']],
    'schema registration disabled' => [['database.register_schemas' => false], LOCALIZATION_TABLES],
    'locale table renamed' => [['database.models.locale' => RenamedLocale::class], ['locales']],
    'locale table moved to another connection' => [['database.models.locale' => SecondaryLocale::class], ['locales']],
]);

it('stops managing a table without dropping it when asked to', function () {
    generateAndMigrate(['locales.driver' => 'database', 'contexts.driver' => 'database']);
    $this->configureLocalization(['contexts.driver' => 'config'], createTables: false);

    $this->artisan('schema:snapshot', ['tables' => ['locale_contexts', 'locale_context_locales'], '--forget' => true, '--force' => true, '--no-interaction' => true])->assertSuccessful();
    $this->artisan('schema:generate', ['--no-interaction' => true])->expectsOutputToContain('Nothing to generate')->assertSuccessful();

    expect(existingTables())->toBe(LOCALIZATION_TABLES);
});

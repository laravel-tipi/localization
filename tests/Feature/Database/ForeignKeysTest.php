<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Tipi\Localization\Actions\CreateLocaleContext;
use Tipi\Localization\Actions\DeleteLocale;
use Tipi\Localization\Actions\DeleteLocaleContext;
use Tipi\Localization\Data\CreateLocaleContextData;
use Tipi\Localization\Tests\TestCase;

/*
 | MySQL and PostgreSQL always enforce foreign keys. SQLite enforces them
 | only when the connection enables them: Laravel runs PRAGMA foreign_keys
 | for "foreign_key_constraints" (true in Laravel's default configuration),
 | and leaves SQLite's default (off) when the option is missing. The
 | membership key is then not enforced by the database, so the actions
 | never rely on its cascade.
 */

it('enforces the membership key on SQLite only when the connection enables foreign keys', function (?bool $enabled) {
    $connection = Arr::except(config('database.connections.testing'), 'foreign_key_constraints');
    config()->set('database.connections.testing', $enabled === null ? $connection : [...$connection, 'foreign_key_constraints' => $enabled]);
    DB::purge('testing');

    $this->configureLocalization(['locales.driver' => 'database', 'contexts.driver' => 'database']);
    DB::table('locale_contexts')->insert(['name' => 'shop']);
    DB::table('locale_context_locales')->insert(['context' => 'shop', 'locale' => 'en']);

    $enforced = TestCase::engine() !== 'sqlite' || $enabled === true;
    $orphan = fn () => DB::table('locale_context_locales')->insert(['context' => 'missing', 'locale' => 'en']);

    $enforced ? expect($orphan)->toThrow(QueryException::class) : $orphan();
    DB::table('locale_contexts')->where('name', 'shop')->delete();

    expect(DB::table('locale_context_locales')->where('context', 'shop')->exists())->toBe(! $enforced)
        ->and(DB::table('locale_context_locales')->where('context', 'missing')->exists())->toBe(! $enforced);
})->with([
    'enabled' => true,
    'disabled' => false,
    'not configured' => null,
]);

it('keeps memberships consistent whether or not the database enforces the key', function (?bool $enabled) {
    $connection = Arr::except(config('database.connections.testing'), 'foreign_key_constraints');
    config()->set('database.connections.testing', $enabled === null ? $connection : [...$connection, 'foreign_key_constraints' => $enabled]);
    DB::purge('testing');

    $this->useDatabaseLocales(['en', 'ka', 'ru'], inactive: ['ru']);
    $this->configureLocalization(['contexts.driver' => 'database']);

    resolve(CreateLocaleContext::class)->execute(new CreateLocaleContextData('shop', ['en', 'ka', 'ru']));
    resolve(CreateLocaleContext::class)->execute(new CreateLocaleContextData('kiosk', ['en', 'ru']));

    resolve(DeleteLocale::class)->execute('ru');
    resolve(DeleteLocaleContext::class)->execute('shop');

    expect(DB::table('locale_context_locales')->orderBy('locale')->get(['context', 'locale'])->map(fn ($row) => (array) $row)->all())
        ->toBe([['context' => 'kiosk', 'locale' => 'en']]);
})->with([
    'enabled' => true,
    'not configured' => null,
]);

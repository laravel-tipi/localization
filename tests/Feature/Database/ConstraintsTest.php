<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/*
 | The integrity rules the database enforces by itself, written directly
 | to the tables (no model, no action): every rule must hold for any
 | client of the database.
 */

beforeEach(fn () => $this->configureLocalization(['locales.driver' => 'database', 'contexts.driver' => 'database']));

/**
 * @param  array<string, mixed>  $attributes
 */
function insertLocale(string $code, array $attributes = []): void
{
    DB::table('locales')->insert(['code' => $code, 'name' => $code, 'native_name' => $code, ...$attributes]);
}

it('applies the column defaults', function () {
    insertLocale('en');
    DB::table('locale_contexts')->insert(['name' => 'shop']);

    expect((array) DB::table('locales')->first())->toEqual([
        'code' => 'en',
        'name' => 'en',
        'native_name' => 'en',
        'native_abbreviation' => null,
        'country_code' => null,
        'text_direction' => 'ltr',
        'position' => 0,
        'is_active' => false,
        'is_default' => false,
    ])->and((array) DB::table('locale_contexts')->first())->toEqual([
        'name' => 'shop',
        'all_locales' => false,
        'default_locale' => null,
    ]);
});

it('stores the longest supported locale code', function () {
    insertLocale('yue-Hant-001');

    expect(DB::table('locales')->value('code'))->toBe('yue-Hant-001');
});

it('allows at most one default locale', function (Closure $second) {
    insertLocale('en', ['is_default' => true]);
    insertLocale('ka');

    expect($second)->toThrow(QueryException::class);

    expect(DB::table('locales')->where('is_default', true)->pluck('code')->all())->toBe(['en']);
})->with([
    'insert' => fn () => insertLocale('ru', ['is_default' => true]),
    'update' => fn () => DB::table('locales')->where('code', 'ka')->update(['is_default' => true]),
]);

it('allows any number of non-default locales, and moving the default', function () {
    insertLocale('en', ['is_default' => true]);
    insertLocale('ka');
    insertLocale('ru', ['is_active' => true]);

    DB::transaction(function (): void {
        DB::table('locales')->where('code', 'en')->update(['is_default' => false]);
        DB::table('locales')->where('code', 'ka')->update(['is_default' => true]);
    });

    expect(DB::table('locales')->count())->toBe(3)
        ->and(DB::table('locales')->where('is_default', true)->value('code'))->toBe('ka');
});

it('rejects invalid values', function (Closure $write) {
    insertLocale('en');

    expect($write)->toThrow(QueryException::class);
})->with([
    'unknown text direction' => fn () => insertLocale('ka', ['text_direction' => 'ttb']),
    'text direction changed to an unknown one' => fn () => DB::table('locales')->update(['text_direction' => 'xyz']),
    'negative position' => fn () => insertLocale('ka', ['position' => -1]),
    'position changed to a negative one' => fn () => DB::table('locales')->update(['position' => -5]),
    'duplicate locale code' => fn () => insertLocale('en'),
    'missing name' => fn () => DB::table('locales')->insert(['code' => 'ka', 'native_name' => 'ka']),
]);

it('accepts both text directions', function () {
    insertLocale('en', ['text_direction' => 'ltr']);
    insertLocale('ar', ['text_direction' => 'rtl']);

    expect(DB::table('locales')->orderBy('code')->pluck('text_direction')->all())->toBe(['rtl', 'ltr']);
});

it('keys contexts and memberships, and deletes memberships with their context', function () {
    DB::table('locale_contexts')->insert(['name' => 'shop']);
    DB::table('locale_context_locales')->insert([['context' => 'shop', 'locale' => 'en'], ['context' => 'shop', 'locale' => 'ka']]);

    expect(fn () => DB::table('locale_contexts')->insert(['name' => 'shop']))->toThrow(QueryException::class)
        ->and(fn () => DB::table('locale_context_locales')->insert(['context' => 'shop', 'locale' => 'en']))->toThrow(QueryException::class)
        ->and(fn () => DB::table('locale_context_locales')->insert(['context' => 'missing', 'locale' => 'en']))->toThrow(QueryException::class);

    DB::table('locale_contexts')->where('name', 'shop')->delete();

    expect(DB::table('locale_context_locales')->count())->toBe(0);
});

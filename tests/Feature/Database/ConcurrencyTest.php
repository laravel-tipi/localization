<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Tipi\Localization\Tests\TestCase;

/*
 | At most one default locale under concurrency: two writers in separate
 | processes and transactions each set a default before either commits.
 | The second waits for the first one's lock and fails once the first
 | commits; exactly one default remains.
 */

/**
 * @return array{0: array<string, mixed>, 1: array<string, mixed>, 2: bool}
 */
function concurrentWriters(string $first, string $second): array
{
    $barrier = TestCase::temporaryDirectory();
    $connection = config('database.connections.testing');

    [$dsn, $init] = match ($connection['driver']) {
        'mysql' => ["mysql:host={$connection['host']};port={$connection['port']};dbname={$connection['database']}", 'SET SESSION innodb_lock_wait_timeout = 15'],
        'pgsql' => ["pgsql:host={$connection['host']};port={$connection['port']};dbname={$connection['database']}", "SET lock_timeout = '15s'"],
        'sqlite' => ["sqlite:{$connection['database']}", 'PRAGMA busy_timeout = 15000'],
    };

    $processes = [];

    foreach (['first' => $first, 'second' => $second] as $role => $sql) {
        $arguments = json_encode([
            'dsn' => $dsn,
            'username' => $connection['username'] ?? null,
            'password' => $connection['password'] ?? null,
            'init' => $init,
            'barrier' => $barrier,
            'role' => $role,
            'sql' => $sql,
        ], JSON_THROW_ON_ERROR);

        $process = proc_open([PHP_BINARY, dirname(__DIR__, 2).'/Support/concurrent-writer.php', $arguments], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $processes[$role] = [$process, $pipes];
    }

    // Let the second writer reach the first one's lock, then release it.
    $deadline = microtime(true) + 20;

    while (! file_exists("{$barrier}/first-done") && microtime(true) < $deadline) {
        usleep(10_000);
    }

    usleep(500_000);
    $blocked = ! file_exists("{$barrier}/second-done");
    touch("{$barrier}/commit");

    $results = [];

    foreach ($processes as $role => [$process, $pipes]) {
        $output = (string) stream_get_contents($pipes[1]);
        $results[$role] = json_decode($output, true) ?? ['ok' => false, 'error' => $output.stream_get_contents($pipes[2])];
        proc_close($process);
    }

    return [$results['first'], $results['second'], $blocked];
}

beforeEach(function () {
    if (TestCase::engine() === 'sqlite') {
        // Separate processes need a database file.
        $file = TestCase::temporaryDirectory().'/database.sqlite';
        touch($file);
        config()->set('database.connections.testing.database', $file);
        DB::purge('testing');
    }

    $this->configureLocalization(['locales.driver' => 'database']);

    foreach (['en', 'ka', 'ru'] as $position => $code) {
        DB::table('locales')->insert(['code' => $code, 'name' => $code, 'native_name' => $code, 'position' => $position, 'is_active' => true]);
    }
});

it('admits exactly one default when two transactions set one concurrently', function (string $first, string $second) {
    [$a, $b, $blocked] = concurrentWriters($first, $second);

    expect($a)->toBe(['ok' => true])
        ->and($blocked)->toBeTrue()
        ->and($b['ok'])->toBeFalse()
        ->and($b['state'])->toBeIn(['23000', '23505'])
        ->and(DB::table('locales')->where('is_default', true)->count())->toBe(1);
})->with([
    'two updates' => ["UPDATE locales SET is_default = TRUE WHERE code = 'en'", "UPDATE locales SET is_default = TRUE WHERE code = 'ka'"],
    'insert and update' => ["INSERT INTO locales (code, name, native_name, is_default) VALUES ('de', 'de', 'de', TRUE)", "UPDATE locales SET is_default = TRUE WHERE code = 'ru'"],
    'two inserts' => ["INSERT INTO locales (code, name, native_name, is_default) VALUES ('de', 'de', 'de', TRUE)", "INSERT INTO locales (code, name, native_name, is_default) VALUES ('fr', 'fr', 'fr', TRUE)"],
]);

it('lets concurrent writers of non-default locales both commit', function () {
    [$a, $b] = concurrentWriters(
        "INSERT INTO locales (code, name, native_name) VALUES ('de', 'de', 'de')",
        "INSERT INTO locales (code, name, native_name) VALUES ('fr', 'fr', 'fr')",
    );

    expect($a)->toBe(['ok' => true])->and($b)->toBe(['ok' => true])
        ->and(DB::table('locales')->count())->toBe(5);
});

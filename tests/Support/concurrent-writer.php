<?php

declare(strict_types=1);

/**
 * One writer of the concurrency tests: its own PDO connection and
 * transaction, synchronized with the other writer through files in a
 * barrier directory. Prints a JSON result: {"ok": true} or the error.
 *
 * Arguments: a JSON object with dsn, username, password, init (session
 * setup), barrier, role ("first" or "second") and sql (one statement).
 *
 *   both:   BEGIN, then wait until both are in a transaction
 *   first:  run the statement, signal "first-done", wait for "commit"
 *   second: wait for "first-done", run the statement (it waits for the
 *           first writer's lock), signal "second-done"
 *   both:   COMMIT (or ROLLBACK after an error)
 */
$options = json_decode($argv[1], true, flags: JSON_THROW_ON_ERROR);
$barrier = $options['barrier'];
$role = $options['role'];

$wait = static function (string $file) use ($barrier): void {
    $deadline = microtime(true) + 20;

    while (! file_exists("{$barrier}/{$file}")) {
        if (microtime(true) > $deadline) {
            fwrite(STDOUT, json_encode(['ok' => false, 'error' => "timeout waiting for {$file}"]));
            exit(1);
        }

        usleep(10_000);
    }
};

$pdo = new PDO($options['dsn'], $options['username'], $options['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec($options['init']);
$pdo->beginTransaction();
touch("{$barrier}/{$role}-ready");
$wait($role === 'first' ? 'second-ready' : 'first-ready');

if ($role === 'second') {
    $wait('first-done');
}

try {
    $pdo->exec($options['sql']);
    $result = ['ok' => true];
} catch (PDOException $exception) {
    $result = ['ok' => false, 'state' => (string) ($exception->errorInfo[0] ?? ''), 'code' => (int) ($exception->errorInfo[1] ?? 0), 'error' => $exception->getMessage()];
}

touch("{$barrier}/{$role}-done");

if ($role === 'first') {
    $wait('commit');
}

$result['ok'] ? $pdo->commit() : $pdo->rollBack();
fwrite(STDOUT, json_encode($result));

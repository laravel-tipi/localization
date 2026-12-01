<?php

declare(strict_types=1);

namespace Tipi\Localization\Tests\Support;

use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;
use Tipi\Localization\Tests\TestCase;

/**
 * A minimal Laravel application in a temporary directory, with this
 * package and DB Schema as its only packages, run in separate processes:
 * its configuration files, "php artisan" and a probe that handles one
 * HTTP request and reports what the request loaded.
 */
final class TemporaryApplication
{
    private function __construct(public readonly string $path) {}

    /**
     * @param  array<string, mixed>  $localization  The application's config/tipi/localization.php.
     */
    public static function create(array $localization): self
    {
        $app = new self(TestCase::temporaryDirectory().'/app');
        $vendor = dirname(__DIR__, 2).'/vendor/autoload.php';

        foreach (['app/Schemas', 'bootstrap/cache', 'config/tipi', 'database/migrations', 'routes', 'storage/framework/cache', 'storage/framework/views', 'storage/logs'] as $directory) {
            File::ensureDirectoryExists("{$app->path}/{$directory}");
        }

        $app->put('bootstrap/app.php', <<<PHP
            <?php

            require '{$vendor}';

            return Illuminate\Foundation\Application::configure(basePath: dirname(__DIR__))
                ->withRouting(web: __DIR__.'/../routes/web.php')
                ->withProviders([Tipi\DbSchema\DbSchemaServiceProvider::class, Tipi\Localization\LocalizationServiceProvider::class], withBootstrapProviders: false)
                ->withMiddleware()
                ->withExceptions()
                ->create();
            PHP);

        $app->put('artisan', <<<'PHP'
            <?php

            $app = require __DIR__.'/bootstrap/app.php';

            exit($app->handleCommand(new Symfony\Component\Console\Input\ArgvInput));
            PHP);

        $app->put('routes/web.php', <<<'PHP'
            <?php

            Tipi\Localization\Facades\Localization::routes(function (): void {
                Illuminate\Support\Facades\Route::get('/', fn () => 'home '.app()->getLocale())->name('home');
            });
            PHP);

        $app->put('probe.php', <<<'PHP'
            <?php

            $app = require __DIR__.'/bootstrap/app.php';
            $kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
            $response = $kernel->handle(Illuminate\Http\Request::create($argv[1]));

            try {
                $config = $app->make(Tipi\Localization\Config\LocalizationConfig::class);
            } catch (Throwable $exception) {
                echo json_encode(['status' => $response->getStatusCode(), 'error' => $exception->getMessage()], JSON_THROW_ON_ERROR);

                exit;
            }

            echo json_encode([
                'cached' => $app->configurationIsCached(),
                'status' => $response->getStatusCode(),
                'body' => $response->getContent(),
                'config' => [
                    'locales.driver' => $config->locales->driver->value,
                    'locales.definitions' => array_column($config->locales->definitions, 'code'),
                    'contexts.default' => $config->contexts->default,
                    'routing.hide_default_locale' => $config->routing->hideDefaultLocale,
                    'routing.switch.uri' => $config->routing->switch->uri,
                    'routing.switch.middleware' => $config->routing->switch->middleware,
                    'preference.cookie' => $config->preference->cookie,
                    'preference.minutes' => $config->preference->minutes,
                    'database.register_schemas' => $config->database->registerSchemas,
                    'database.models.locale' => $config->database->localeModel,
                ],
                'schema_classes' => array_values(array_filter(
                    get_declared_classes(),
                    fn (string $class): bool => (str_starts_with($class, 'Tipi\\DbSchema\\') && $class !== Tipi\DbSchema\DbSchemaServiceProvider::class)
                        || str_starts_with($class, 'Tipi\\Localization\\Schemas\\'),
                )),
                'registry_resolved' => $app->resolved(Tipi\DbSchema\SchemaRegistry::class),
                'connections' => array_keys($app['db']->getConnections()),
            ], JSON_THROW_ON_ERROR);
            PHP);

        $app->put('config/app.php', "<?php\n\nreturn ['key' => 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=', 'env' => 'production', 'debug' => true];\n");
        $app->put('config/database.php', "<?php\n\nreturn ['default' => 'sqlite', 'connections' => ['sqlite' => ['driver' => 'sqlite', 'database' => database_path('database.sqlite'), 'prefix' => '', 'foreign_key_constraints' => true]], 'migrations' => ['table' => 'migrations']];\n");
        $app->put('config/session.php', "<?php\n\nreturn ['driver' => 'array'];\n");
        $app->put('config/tipi/localization.php', '<?php return '.var_export($localization, true).";\n");
        $app->put('database/database.sqlite', '');

        return $app;
    }

    /**
     * @return array{0: int, 1: string} The exit code and the output.
     */
    public function artisan(string ...$arguments): array
    {
        $process = new Process([PHP_BINARY, 'artisan', ...$arguments, '--no-interaction'], $this->path);
        $process->run();

        return [(int) $process->getExitCode(), $process->getOutput().$process->getErrorOutput()];
    }

    /**
     * Handle one GET request in a new process.
     *
     * @return array<string, mixed>
     */
    public function probe(string $uri): array
    {
        $process = new Process([PHP_BINARY, 'probe.php', $uri], $this->path);
        $process->mustRun();

        return json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
    }

    private function put(string $file, string $contents): void
    {
        File::put("{$this->path}/{$file}", $contents);
    }
}

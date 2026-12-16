<?php

declare(strict_types=1);

namespace Tipi\Localization;

use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Foundation\CachesConfiguration;
use Illuminate\Contracts\Foundation\CachesRoutes;
use Illuminate\Routing\Router;
use Illuminate\Routing\UrlGenerator;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;
use Tipi\DbSchema\SchemaRegistry;
use Tipi\Localization\Config\ContextsConfig;
use Tipi\Localization\Config\DatabaseConfig;
use Tipi\Localization\Config\LocalesConfig;
use Tipi\Localization\Config\LocalizationConfig;
use Tipi\Localization\Config\PreferenceConfig;
use Tipi\Localization\Config\RoutingConfig;
use Tipi\Localization\Config\SwitchRouteConfig;
use Tipi\Localization\Contracts\LocaleContextRepository;
use Tipi\Localization\Contracts\LocaleRepository;
use Tipi\Localization\Enums\StorageDriver;
use Tipi\Localization\Exceptions\InvalidLocalizationConfigurationException;
use Tipi\Localization\Http\Middleware\UseLocaleContext;
use Tipi\Localization\Models\Locale;
use Tipi\Localization\Models\LocaleContext;
use Tipi\Localization\Policies\LocaleContextPolicy;
use Tipi\Localization\Policies\LocalePolicy;
use Tipi\Localization\Repositories\ConfigLocaleContextRepository;
use Tipi\Localization\Repositories\ConfigLocaleRepository;
use Tipi\Localization\Repositories\DatabaseLocaleContextRepository;
use Tipi\Localization\Repositories\DatabaseLocaleRepository;
use Tipi\Localization\Routing\LocalizedRoutes;
use Tipi\Localization\Routing\LocalizedUrlGenerator;
use Tipi\Localization\Routing\RoutingContextResolver;
use Tipi\Localization\Schemas\LocaleContextMembershipSchema;
use Tipi\Localization\Schemas\LocaleContextSchema;
use Tipi\Localization\Schemas\LocaleSchema;

/**
 * Registers the package lazily: the configuration is validated when a
 * service first needs it, the schemas are registered only when a
 * schema:* command resolves DB Schema's registry, and the policies only
 * when the gate is resolved.
 */
final class LocalizationServiceProvider extends PackageServiceProvider
{
    public const string CONFIG = 'tipi.localization';

    /**
     * Option groups merged key by key with the package defaults, parents
     * before children. Lists (definitions, middleware) are replaced.
     */
    private const array NESTED_GROUPS = ['locales', 'contexts', 'routing', 'routing.switch', 'preference', 'database', 'database.models'];

    public function configurePackage(Package $package): void
    {
        $package
            ->name('localization')
            ->hasConfigFile('tipi/localization')
            ->hasRoute('localization');
    }

    public function packageRegistered(): void
    {
        $this->mergeNestedConfigGroups();
        $this->registerConfiguration();
        $this->registerServices();
        $this->registerSchemas();
    }

    public function packageBooted(): void
    {
        $this->app->make(Router::class)->aliasMiddleware('localization.context', UseLocaleContext::class);

        // route('wines.show') for logical localized names. Laravel consults
        // this resolver only when no route has the exact name.
        $this->callAfterResolving('url', static function (UrlGenerator $url, Application $app): void {
            $url->resolveMissingNamedRoutesUsing(
                static fn (mixed $name, mixed $parameters, mixed $absolute): ?string => is_string($name)
                    ? $app->make(LocalizedUrlGenerator::class)->resolveMissing($name, $parameters, (bool) $absolute)
                    : null,
            );
        });

        // Every route file and provider has registered its routes by now,
        // so this also catches regular routes added after
        // Localization::routes(). route:cache boots a fresh application,
        // so a collision fails the cache build; a cached application is
        // not checked again.
        $this->app->booted(static function (Application $app): void {
            if (! ($app instanceof CachesRoutes && $app->routesAreCached())) {
                $app->make(LocalizedRoutes::class)->validate();
            }
        });

        // Registered for the package models, so custom models (subclasses)
        // use them too. An application replaces them with Gate::policy()
        // or a policy Laravel discovers for its own model class.
        $this->callAfterResolving(Gate::class, static function (Gate $gate): void {
            $gate->policy(Locale::class, LocalePolicy::class);
            $gate->policy(LocaleContext::class, LocaleContextPolicy::class);
        });
    }

    /**
     * Laravel merges the package configuration one level deep, so an
     * application that overrides a single option of a group would lose the
     * group's other options. The groups are merged key by key; a group that
     * is not an array is left as configured, for LocalizationConfig to
     * report. A cached configuration was merged before it was cached.
     */
    private function mergeNestedConfigGroups(): void
    {
        if ($this->app instanceof CachesConfiguration && $this->app->configurationIsCached()) {
            return;
        }

        $config = $this->app->make(Repository::class);
        $defaults = require $this->package->basePath('/../config/tipi/localization.php');

        foreach (self::NESTED_GROUPS as $group) {
            $key = self::CONFIG.'.'.$group;
            $configured = $config->get($key);

            if (is_array($configured)) {
                $config->set($key, array_replace(data_get($defaults, $group), $configured));
            }
        }
    }

    /**
     * The configuration objects, validated when first resolved. The groups
     * are the root object's own instances.
     */
    private function registerConfiguration(): void
    {
        $this->app->singleton(LocalizationConfig::class, static function (Application $app): LocalizationConfig {
            $config = $app->make(Repository::class)->get(self::CONFIG);

            if (! is_array($config)) {
                throw InvalidLocalizationConfigurationException::invalid('', 'an array', $config);
            }

            return LocalizationConfig::fromArray($config);
        });

        $this->app->singleton(LocalesConfig::class, static fn (Application $app): LocalesConfig => $app->make(LocalizationConfig::class)->locales);
        $this->app->singleton(ContextsConfig::class, static fn (Application $app): ContextsConfig => $app->make(LocalizationConfig::class)->contexts);
        $this->app->singleton(RoutingConfig::class, static fn (Application $app): RoutingConfig => $app->make(LocalizationConfig::class)->routing);
        $this->app->singleton(SwitchRouteConfig::class, static fn (Application $app): SwitchRouteConfig => $app->make(RoutingConfig::class)->switch);
        $this->app->singleton(PreferenceConfig::class, static fn (Application $app): PreferenceConfig => $app->make(LocalizationConfig::class)->preference);
        $this->app->singleton(DatabaseConfig::class, static fn (Application $app): DatabaseConfig => $app->make(LocalizationConfig::class)->database);
    }

    private function registerServices(): void
    {
        $this->app->bind(
            LocaleRepository::class,
            static fn (Application $app): LocaleRepository => match ($app->make(LocalesConfig::class)->driver) {
                StorageDriver::Config => $app->make(ConfigLocaleRepository::class),
                StorageDriver::Database => $app->make(DatabaseLocaleRepository::class),
            },
        );

        $this->app->bind(
            LocaleContextRepository::class,
            static fn (Application $app): LocaleContextRepository => match ($app->make(ContextsConfig::class)->driver) {
                StorageDriver::Config => $app->make(ConfigLocaleContextRepository::class),
                StorageDriver::Database => $app->make(DatabaseLocaleContextRepository::class),
            },
        );

        // Per request / per queued job: reset by Laravel and Octane.
        $this->app->singleton(RoutingContextResolver::class);
        $this->app->scoped(LocaleRegistry::class);
        $this->app->scoped(LocaleContexts::class);
        $this->app->scoped(Localization::class);
    }

    /**
     * The tables of the configured "database" drivers, registered with
     * DB Schema when one of its commands resolves the registry; ordinary
     * requests never run this.
     */
    private function registerSchemas(): void
    {
        $this->callAfterResolving(SchemaRegistry::class, static function (SchemaRegistry $registry, Application $app): void {
            $config = $app->make(LocalizationConfig::class);

            if (! $config->database->registerSchemas) {
                return;
            }

            if ($config->locales->driver === StorageDriver::Database) {
                $registry->register(LocaleSchema::class);
            }

            if ($config->contexts->driver === StorageDriver::Database) {
                $registry->register([LocaleContextSchema::class, LocaleContextMembershipSchema::class]);
            }
        });
    }
}

# Changelog

## Unreleased

### Added
- Routing context per request: `Localization::resolveRoutingContextUsing(fn (Request $request): ?string => ...)` chooses the locale context of localized routes for a request (a market's context, say); null keeps the default context. Route locales, the hidden default locale and its redirect, root negotiation, URL generation, `alternates()`, `switchUrl()` and the switch endpoint use it. `Localization::routingContext()` and `LocaleContexts::routing()` return it.
- A context none of whose locales is active throws `InvalidLocaleContextException` when resolved.

### Changed
- Contexts no longer have to contain the global default locale. A context that leaves it out must name its own default; a context without one still follows the global default, which must be one of its locales. When a context lost its own default and does not offer the global default, its first active locale is its default.
- `MakeLocaleDefault` no longer adds the new default to every context. Contexts keep their locales; database contexts that followed the global default and don't list the new one get the previous default stored as their own, and config contexts in that situation reject the change (it rejected config contexts not listing the new default before).
- `LocaleContexts::default()` is the configured default context; localized routes use `LocaleContexts::routing()`, which is the same context unless a resolver chooses another.

## 0.3.0

The database tables are declared with [laravel-tipi/db-schema](https://github.com/laravel-tipi/db-schema) 0.2 instead of published migrations, and the configuration moves to `config/tipi/localization.php` with nested, validated groups. Both are breaking changes; see "Upgrading from 0.2" below.

### Added
- Schema classes for the package tables (`Schemas\LocaleSchema`, `Schemas\LocaleContextSchema`, `Schemas\LocaleContextMembershipSchema`), registered with DB Schema for the configured `database` drivers only. Applications create the tables with `php artisan schema:generate` and `php artisan migrate`, and `schema:status` reports drift.
- Abstract column classes (`LocaleColumns`, `LocaleContextColumns`, `LocaleContextMembershipColumns`) for applications that declare the tables themselves, with `database.register_schemas` set to `false`.
- Database-level rules on every engine: valid text directions (`ENUM` on MySQL, a CHECK constraint on PostgreSQL and SQLite) and non-negative positions (a CHECK constraint), in addition to at most one default locale and the membership foreign key.
- Configuration objects for each group (`LocalesConfig`, `ContextsConfig`, `RoutingConfig`, `SwitchRouteConfig`, `PreferenceConfig`, `DatabaseConfig`), bound in the container as the instances `LocalizationConfig` owns.
- PostgreSQL 15 and 18, and SQLite 3.37, in CI.

### Changed
- Configuration file `config/tipi/localization.php`, key `tipi.localization`, in five groups: `locales` (`driver`, `default`, `definitions`), `contexts` (`driver`, `default`, `definitions`), `routing` (`hide_default_locale`, `negotiate_root_locale`, `root_route`, `switch`), `preference` and `database` (`register_schemas`, `models`). Groups are merged key by key with the package defaults, so a published file may override single options.
- The configuration rejects unknown keys and values of the wrong type instead of casting or ignoring them. Configured locales and context names are checked by the components that use them, with the rules of the management actions, and errors name the configuration key.
- `InvalidLocaleConfigurationException` is now `InvalidLocalizationConfigurationException` (an `InvalidArgumentException`).
- `LocalizationConfig` exposes the groups (`$config->locales->driver`, `$config->contexts->default`, `$config->database->localeModel`, ...) instead of flat properties; it is built with `LocalizationConfig::fromArray()`.
- The repository contracts (`Contracts\LocaleRepository`, `Contracts\LocaleContextRepository`) and the repositories are `@internal`: the registry and contexts are the public API, and the provider chooses the implementation from the configured driver.
- Services depend on the configuration group they use. The policies are registered for the package models when the gate is first resolved, and apply to custom models (subclasses).
- The "one default" index is named `tipi_localization_one_default` on every engine and for any table name (it was `locales_one_default`). On MySQL it uses DB Schema's invisible generated column of the same name instead of the `default_guard` column; `Models\Locale` no longer hides `default_guard`.

### Removed
- The published migrations (`create_locales_table`, `create_locale_contexts_tables`) and the `localization-migrations` publish tag.
- The `policies` option: replace a policy with `Gate::policy()` or a policy Laravel discovers for your model.
- MariaDB support (DB Schema supports MySQL 8.4, PostgreSQL 15+ and SQLite 3.37+).

### Fixed
- Requires `laravel-tipi/support` ^1.0.12: earlier versions lack `Locale::$nativeAbbreviation`, which the locale repositories pass.

### Upgrading from 0.2
1. Publish the new configuration (`php artisan vendor:publish --tag=localization-config`), move your settings into its groups and delete `config/localization.php`.
2. Replace `config('localization.policies.*')` with `Gate::policy()` calls.
3. Existing tables: adopt them instead of running the old migrations, then generate the difference. Verified on MySQL 8.4, PostgreSQL 15 and SQLite:
   - SQLite only: DB Schema adopts expressions only in canonical form, so first recreate the index as `DROP INDEX locales_one_default; CREATE UNIQUE INDEX "locales_one_default" on "locales" ("is_default") where ("is_default" = 1)`.
   - `php artisan schema:snapshot --all --from=database` records the live tables.
   - `php artisan schema:generate` shows the changes and asks for the decisions and approvals: `--resolve=locales.text_direction=modify` on every engine, plus `--resolve=locales.default_guard=drop` on MySQL. On every engine the migration replaces the `locales_one_default` index with `tipi_localization_one_default` (in one transaction on PostgreSQL and SQLite, in one `ALTER TABLE` on MySQL). On MySQL it replaces `default_guard` with the invisible marker column, converts `text_direction` to `ENUM('ltr','rtl')` and `position` from `INT UNSIGNED` to `INT` with a CHECK (copying the table); on PostgreSQL it adds the two CHECK constraints; on SQLite it rebuilds the tables with the declared lengths and checks. Rows are kept; values that break the new rules make the migration fail without changes.
   - `php artisan migrate`, then `php artisan schema:status` reports every table as up to date.
4. Code reading `LocalizationConfig` properties uses the groups (for example `$config->database->localeModel`, `$config->contexts->default`, `$config->locales->driver`).

## 0.2.0

A rewrite around locale contexts. It shares no configuration or schema with 0.1 and has no upgrade path from it: install it as a new package.

### Added
- Laravel's `route()`, `to_route()`, `redirect()->route()` and signed URLs resolve logical localized names (via `resolveMissingNamedRoutesUsing`), with an optional `locale` parameter. `Localization::hasRoute()`.
- Errors for duplicate localized route names and for names also used by a regular route, in any registration order (checked at registration and again after boot), and a reserved-segment policy for locale codes equal to static route segments.
- `LocaleContext::isDefault()` for the context default (`Locale::isDefault()` stays the global default).
- CI matrix for SQLite, MySQL, MariaDB and PostgreSQL.
- Locale contexts (config- or database-backed) with per-context defaults and preferences.
- Context management actions: `CreateLocaleContext`, `UpdateLocaleContext`, `DeleteLocaleContext`.
- `DeleteLocale` and `ReorderLocales` actions; `position` column for deterministic ordering.
- Locale switch endpoint, `switchUrl()`, `switcher()`, `alternates()`, `currentUrl()`, `routeIs()`, `currentRouteName()`, `select()`, `preference()`, `negotiate()`.
- `UseLocaleContext` middleware (`localization.context:{name}`).
- MariaDB support.
- Management actions require locales and contexts to share one database connection when both are stored, so combined changes are atomic.

### Removed
- `localized_route()` helper (use `route()`).

### Fixed
- Negotiation fell back to the first locale instead of the default, and crashed on regional codes.
- Root negotiation trapped visitors in a previously visited locale.
- Unprefixed catch-all routes captured locale prefixes; unnamed routes redirected to the wrong page.
- Default-locale redirects broke POST requests and used 302.
- `selectLocale()` never persisted its cookie; visits overwrote preferences and sent `Set-Cookie` on every response.
- The current locale went stale after `App::setLocale()`/`withLocale()` and threw for unsupported app locales.
- `localizedUrl()` threw on non-localized pages, turning 404s into 500s.
- Route parameters were shifted by the `{locale}` parameter in closures and scalar controller arguments.
- `locales_table` was ignored; `code` column too short; transactions used the default connection instead of the models' connection.
- Authorization allowed every authenticated user by default.

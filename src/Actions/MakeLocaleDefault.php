<?php

declare(strict_types=1);

namespace Tipi\Localization\Actions;

use Tipi\Localization\Config\DatabaseConfig;
use Tipi\Localization\Contexts\LocaleContextDefinition;
use Tipi\Localization\Database\LocalizationDatabase;
use Tipi\Localization\Exceptions\InvalidLocaleOperationException;
use Tipi\Localization\Exceptions\LocaleNotFoundException;
use Tipi\Localization\LocaleContexts;
use Tipi\Localization\Models\Locale;

/**
 * Makes an active locale the global default.
 *
 * Contexts keep the locales they list and the default they have. A
 * context without a default of its own follows the global default; when
 * it does not list the new default, it keeps the one it had: with
 * database contexts that default is stored for it in the same
 * transaction, with config contexts the change is rejected (give the
 * context a "default" in the config first).
 */
final readonly class MakeLocaleDefault
{
    public function __construct(
        private LocalizationDatabase $database,
        private LocaleContexts $contexts,
        private DatabaseConfig $config,
    ) {}

    /**
     * @throws LocaleNotFoundException
     * @throws InvalidLocaleOperationException
     */
    public function execute(string $code): Locale
    {
        $this->database->ensureLocalesDriver();

        return $this->database->transaction(function () use ($code): Locale {
            $this->database->lockDefaultLocale();
            $locale = $this->database->lockLocale($code);

            if (! $locale->is_active) {
                throw new InvalidLocaleOperationException(
                    "Locale [{$code}] is inactive and cannot be the default. Activate it first.",
                );
            }

            if ($locale->is_default) {
                throw new InvalidLocaleOperationException("Locale [{$code}] is already the default locale.");
            }

            $model = $this->config->localeModel;
            $previous = (string) $model::query()->where('is_default', true)->value('code');

            // Contexts that follow the global default but would not support
            // the new one keep following the current default.
            $following = $this->contexts->definitions()->filter(
                fn (LocaleContextDefinition $definition): bool => $definition->default === null && ! $definition->includes($code),
            );

            if ($following->isNotEmpty() && ! $this->database->contextsAreStored()) {
                throw new InvalidLocaleOperationException(
                    "Locale [{$code}] cannot be the default because these contexts follow the global default and do not include it: "
                    .$following->keys()->implode(', ').'. Give them a "default" in [tipi.localization.contexts.definitions] first.',
                );
            }

            $model::query()->whereKeyNot($code)->where('is_default', true)->update(['is_default' => false]);

            $locale->is_default = true;
            $locale->save();

            $this->database->flush();

            foreach ($following as $definition) {
                $this->database->saveContext(new LocaleContextDefinition(
                    name: $definition->name,
                    locales: $definition->locales,
                    default: $previous,
                    required: $definition->required,
                    persisted: true,
                ));
            }

            return $locale;
        });
    }
}

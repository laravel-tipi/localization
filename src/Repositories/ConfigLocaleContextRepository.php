<?php

declare(strict_types=1);

namespace Tipi\Localization\Repositories;

use Illuminate\Support\Collection;
use Tipi\Localization\Config\ContextsConfig;
use Tipi\Localization\Contexts\LocaleContextDefinition;
use Tipi\Localization\Contracts\LocaleContextRepository;
use Tipi\Localization\Exceptions\InvalidLocalizationConfigurationException;
use Tipi\Localization\Support\ContextName;

/**
 * The configured contexts (tipi.localization.contexts.definitions), plus
 * the default context when it is not defined (every active locale). They
 * are "required": they always exist and cannot be deleted. Their names are
 * checked here; the other context invariants depend on the registry and
 * are checked by LocaleContextValidator when a context is resolved.
 *
 * @internal
 */
final readonly class ConfigLocaleContextRepository implements LocaleContextRepository
{
    public function __construct(
        private ContextsConfig $config,
    ) {}

    /**
     * @throws InvalidLocalizationConfigurationException
     */
    public function all(): Collection
    {
        foreach ([...array_keys($this->config->definitions), $this->config->default] as $name) {
            $this->ensureValidName((string) $name);
        }

        $definitions = [...$this->config->definitions];
        $definitions[$this->config->default] ??= ['locales' => null, 'default' => null];

        return (new Collection($definitions))->map(
            fn (array $context, string $name): LocaleContextDefinition => new LocaleContextDefinition(
                name: $name,
                locales: $context['locales'],
                default: $context['default'],
                required: true,
                persisted: false,
            ),
        );
    }

    /**
     * @throws InvalidLocalizationConfigurationException
     */
    private function ensureValidName(string $name): void
    {
        if (ContextName::isValid($name)) {
            return;
        }

        throw InvalidLocalizationConfigurationException::rejected(
            isset($this->config->definitions[$name]) ? "contexts.definitions.{$name}" : 'contexts.default',
            "[{$name}] is not a valid context name: it must start with a lowercase letter and contain only lowercase letters, digits, \"-\" and \"_\" (max ".ContextName::MAX_LENGTH.' characters).',
        );
    }
}

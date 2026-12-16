<?php

declare(strict_types=1);

namespace Tipi\Localization\Rules;

use Illuminate\Validation\Rule;
use Tipi\Localization\Config\ContextsConfig;
use Tipi\Localization\Config\DatabaseConfig;
use Tipi\Localization\Support\ContextName;

/**
 * Form validation rules matching the context DTOs. Context invariants
 * (a default when the global default is left out, default is a member, ...) depend on the
 * registry and are enforced by the actions, which throw
 * InvalidLocaleContextException with an explanation.
 */
final class LocaleContextRules
{
    /**
     * @return array<string, list<mixed>>
     */
    public static function create(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:'.ContextName::MAX_LENGTH,
                'regex:/^'.ContextName::PATTERN.'$/',
                Rule::unique(resolve(DatabaseConfig::class)->contextModel, 'name'),
                Rule::notIn(self::declaredNames()),
            ],
            ...self::update(),
        ];
    }

    /**
     * @return array<string, list<mixed>>
     */
    public static function update(): array
    {
        return [
            'locales' => ['nullable', 'array', 'min:1'],
            'locales.*' => ['string', 'distinct', new LocaleCode],
            'default' => ['nullable', 'string', new LocaleCode],
        ];
    }

    /**
     * Contexts declared in configuration, which always exist.
     *
     * @return list<string>
     */
    private static function declaredNames(): array
    {
        $config = resolve(ContextsConfig::class);

        return array_values(array_unique([...array_map(strval(...), array_keys($config->definitions)), $config->default]));
    }
}

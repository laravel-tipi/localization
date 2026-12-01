<?php

declare(strict_types=1);

namespace Tipi\Localization\Config;

use Tipi\Localization\Concerns\ValidatesConfiguration;
use Tipi\Localization\Exceptions\InvalidLocalizationConfigurationException;
use Tipi\Localization\Models\Locale;
use Tipi\Localization\Models\LocaleContext;

/**
 * Database storage (tipi.localization.database). The models carry the
 * table names and connections, so there is one place to configure them.
 */
final readonly class DatabaseConfig
{
    use ValidatesConfiguration;

    private const array KEYS = ['register_schemas', 'models'];

    private const array MODEL_KEYS = ['locale', 'context'];

    /**
     * @param  bool  $registerSchemas  Register the package schemas with laravel-tipi/db-schema.
     * @param  class-string<Locale>  $localeModel
     * @param  class-string<LocaleContext>  $contextModel
     */
    private function __construct(
        public bool $registerSchemas,
        public string $localeModel,
        public string $contextModel,
    ) {}

    /**
     * @param  array<array-key, mixed>  $config
     *
     * @throws InvalidLocalizationConfigurationException
     */
    public static function fromArray(array $config): self
    {
        self::assertKnownKeys($config, 'database', self::KEYS);

        $models = self::arrayValue($config['models'] ?? null, 'database.models');
        self::assertKnownKeys($models, 'database.models', self::MODEL_KEYS);

        return new self(
            registerSchemas: self::boolValue($config['register_schemas'] ?? null, 'database.register_schemas'),
            localeModel: self::subclassOf($models['locale'] ?? null, 'database.models.locale', Locale::class),
            contextModel: self::subclassOf($models['context'] ?? null, 'database.models.context', LocaleContext::class),
        );
    }
}

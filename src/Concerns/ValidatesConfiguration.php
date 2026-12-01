<?php

declare(strict_types=1);

namespace Tipi\Localization\Concerns;

use BackedEnum;
use ReflectionEnum;
use Tipi\Localization\Exceptions\InvalidLocalizationConfigurationException;

/**
 * Validation shared by the configuration objects. Values are checked,
 * never cast: a value of the wrong type is reported with its key instead
 * of being coerced into something that was not configured.
 *
 * @internal
 */
trait ValidatesConfiguration
{
    /**
     * @param  array<array-key, mixed>  $config
     * @param  list<string>  $allowed
     *
     * @throws InvalidLocalizationConfigurationException
     */
    private static function assertKnownKeys(array $config, string $prefix, array $allowed): void
    {
        foreach (array_keys($config) as $key) {
            if (! in_array($key, $allowed, true)) {
                throw InvalidLocalizationConfigurationException::unknownKey(ltrim("{$prefix}.{$key}", '.'), $allowed);
            }
        }
    }

    /**
     * @return array<array-key, mixed>
     *
     * @throws InvalidLocalizationConfigurationException
     */
    private static function arrayValue(mixed $value, string $key): array
    {
        return is_array($value) ? $value : throw InvalidLocalizationConfigurationException::invalid($key, 'an array', $value);
    }

    /**
     * @return list<mixed>
     *
     * @throws InvalidLocalizationConfigurationException
     */
    private static function listValue(mixed $value, string $key): array
    {
        return is_array($value) && array_is_list($value)
            ? $value
            : throw InvalidLocalizationConfigurationException::invalid($key, 'a list', $value);
    }

    /**
     * @throws InvalidLocalizationConfigurationException
     */
    private static function boolValue(mixed $value, string $key): bool
    {
        return is_bool($value) ? $value : throw InvalidLocalizationConfigurationException::invalid($key, 'a boolean', $value);
    }

    /**
     * @throws InvalidLocalizationConfigurationException
     */
    private static function positiveInt(mixed $value, string $key): int
    {
        return is_int($value) && $value > 0
            ? $value
            : throw InvalidLocalizationConfigurationException::invalid($key, 'a positive integer', $value);
    }

    /**
     * @throws InvalidLocalizationConfigurationException
     */
    private static function nonEmptyString(mixed $value, string $key): string
    {
        return is_string($value) && trim($value) !== ''
            ? $value
            : throw InvalidLocalizationConfigurationException::invalid($key, 'a non-empty string', $value);
    }

    /**
     * @throws InvalidLocalizationConfigurationException
     */
    private static function nullableNonEmptyString(mixed $value, string $key): ?string
    {
        return $value === null ? null : self::nonEmptyString($value, $key);
    }

    /**
     * @template T of BackedEnum
     *
     * @param  class-string<T>  $enum
     * @return T
     *
     * @throws InvalidLocalizationConfigurationException
     */
    private static function enumValue(mixed $value, string $key, string $enum): BackedEnum
    {
        $case = get_debug_type($value) === (string) (new ReflectionEnum($enum))->getBackingType()
            ? $enum::tryFrom($value)
            : null;

        return $case ?? throw InvalidLocalizationConfigurationException::invalid(
            $key,
            'one of "'.implode('", "', array_map(static fn (BackedEnum $case): string => (string) $case->value, $enum::cases())).'"',
            $value,
        );
    }

    /**
     * @template T of object
     *
     * @param  class-string<T>  $base
     * @return class-string<T>
     *
     * @throws InvalidLocalizationConfigurationException
     */
    private static function subclassOf(mixed $value, string $key, string $base): string
    {
        return is_string($value) && is_a($value, $base, true)
            ? $value
            : throw InvalidLocalizationConfigurationException::invalid($key, "a class extending [{$base}]", $value);
    }
}

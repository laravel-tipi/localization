<?php

declare(strict_types=1);

namespace Tipi\Localization\Exceptions;

use InvalidArgumentException;
use Throwable;

/**
 * The package configuration (tipi.localization) is malformed. Thrown when
 * a configuration object or the configured locales are first used, never
 * while the application boots.
 */
final class InvalidLocalizationConfigurationException extends InvalidArgumentException implements LocalizationException
{
    public const string ROOT = 'tipi.localization';

    /**
     * @param  string  $key  The offending key below the root, or '' for the root itself.
     */
    public static function invalid(string $key, string $expectation, mixed $value): self
    {
        return new self('Invalid configuration ['.self::key($key)."]: expected {$expectation}, ".get_debug_type($value).' given.');
    }

    /**
     * @param  list<string>  $allowed
     */
    public static function unknownKey(string $key, array $allowed): self
    {
        return new self('Unknown configuration key ['.self::key($key).'], expected one of: '.implode(', ', $allowed).'.');
    }

    /**
     * A value that is well-formed but breaks a rule of the component that
     * uses it (a malformed locale code, an unknown default locale, ...).
     */
    public static function rejected(string $key, string $reason, ?Throwable $previous = null): self
    {
        return new self('Invalid configuration ['.self::key($key)."]: {$reason}", previous: $previous);
    }

    public static function switchRouteDisabled(): self
    {
        return new self('The locale switch route is disabled (['.self::key('routing.switch.enabled').'] is false).');
    }

    private static function key(string $key): string
    {
        return $key === '' ? self::ROOT : self::ROOT.'.'.$key;
    }
}

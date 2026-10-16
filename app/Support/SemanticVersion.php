<?php

namespace App\Support;

/**
 * Numeric MAJOR.MINOR.PATCH comparison for the plugin version contract.
 * A leading "v" and a pre-release or build suffix are ignored
 * ("v1.4.0-beta.1" is 1.4.0), and a
 * string that is not a version parses to null.
 */
class SemanticVersion
{
    /**
     * MAJOR.MINOR.PATCH with an optional leading "v" and suffix, as the
     * plugin's PluginVersion parses it. PluginTraffic::pluginVersions()
     * applies the same pattern in Mongo, which is why parts are capped at
     * nine digits ($toInt).
     */
    public const PATTERN = '/^v?(\d{1,9})\.(\d{1,9})\.(\d{1,9})(?:[-+].*)?$/';

    /**
     * @return array{0: int, 1: int, 2: int}|null
     */
    public static function parse(mixed $version): ?array
    {
        if (! is_string($version) || preg_match(self::PATTERN, trim($version), $parts) !== 1) {
            return null;
        }

        return [(int) $parts[1], (int) $parts[2], (int) $parts[3]];
    }

    /** The version as MAJOR.MINOR.PATCH, or null when it does not parse. */
    public static function normalize(mixed $version): ?string
    {
        $parts = self::parse($version);

        return $parts === null ? null : implode('.', $parts);
    }

    /** Whether $version is lower than $minimum; false when either does not parse. */
    public static function isBelow(mixed $version, mixed $minimum): bool
    {
        $version = self::parse($version);
        $minimum = self::parse($minimum);

        return $version !== null && $minimum !== null && $version < $minimum;
    }
}

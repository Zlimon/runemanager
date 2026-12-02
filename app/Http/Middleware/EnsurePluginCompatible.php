<?php

namespace App\Http\Middleware;

use App\Support\SemanticVersion;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuses (426 Upgrade Required) a plugin this site cannot talk to: one that
 * sends no valid X-RuneManager-Protocol (an integer) or X-RuneManager-Plugin
 * (a version), whose protocol is outside `runemanager.plugin.protocol`, or
 * whose version is below `runemanager.plugin.min_version`. 1.0.0 is the
 * baseline, so `min_version` defaults to it. `GET /api/plugin/meta` is
 * exempt, because the plugin reads it to find out what this site accepts.
 *
 * Runs on the whole `api` group after LogPluginRequest, so a refusal is
 * still logged.
 */
class EnsurePluginCompatible
{
    /** The oldest plugin version that can exist; the floor when PLUGIN_MIN_VERSION is unset. */
    public const BASELINE_VERSION = '1.0.0';

    public const VERSION_HEADER = 'X-RuneManager-Plugin';

    public const PROTOCOL_HEADER = 'X-RuneManager-Protocol';

    public const REASON_HEADER = 'Upgrade-Required-Reason';

    public const PLUGIN_OUTDATED = 'plugin_outdated';

    public const SERVER_OUTDATED = 'server_outdated';

    /** The protocol a request declares, or null when the header is missing or not an integer. */
    public static function protocol(Request $request): ?int
    {
        $protocol = trim((string) $request->header(self::PROTOCOL_HEADER));

        return preg_match('/^\d{1,9}$/', $protocol) === 1 ? (int) $protocol : null;
    }

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $range = config('runemanager.plugin.protocol');
        $protocol = self::protocol($request);
        $minVersion = SemanticVersion::normalize(config('runemanager.plugin.min_version')) ?? self::BASELINE_VERSION;
        $version = SemanticVersion::parse($request->header(self::VERSION_HEADER));

        if ($protocol === null || $version === null) {
            return $this->refuse(self::PLUGIN_OUTDATED, "This RuneManager site requires the RuneManager plugin {$minVersion} or newer. Update RuneManager in the Plugin Hub.", $minVersion, $range);
        }

        if ($protocol > $range['max']) {
            return $this->refuse(self::SERVER_OUTDATED, 'This RuneManager site is older than your plugin. Ask the site owner to update it.', $minVersion, $range);
        }

        if ($protocol < $range['min']) {
            return $this->refuse(self::PLUGIN_OUTDATED, 'This RuneManager site needs a newer plugin. Update RuneManager in the Plugin Hub.', $minVersion, $range);
        }

        if ($version < SemanticVersion::parse($minVersion)) {
            return $this->refuse(self::PLUGIN_OUTDATED, "This RuneManager site needs plugin version {$minVersion} or newer. Update RuneManager in the Plugin Hub.", $minVersion, $range);
        }

        return $next($request);
    }

    /**
     * @param  array{min: int, max: int}  $range
     */
    private function refuse(string $reason, string $message, string $minVersion, array $range): Response
    {
        return response()->json([
            'error' => 'upgrade_required',
            'message' => $message,
            'min_plugin_version' => $minVersion,
            'protocol' => ['min' => $range['min'], 'max' => $range['max']],
        ], 426, [self::REASON_HEADER => $reason]);
    }
}

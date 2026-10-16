<?php

namespace App\Services\Plugin;

use App\Support\Instance;
use App\Support\SemanticVersion;

/**
 * What this site tells the plugin at `GET /api/plugin/meta`: its version, the
 * protocol range and plugin versions it accepts, its mode, and which push
 * families it takes. The plugin skips a family whose key is missing or false,
 * which is how a newer plugin copes with an older site, so a key is only
 * ever added here, never renamed.
 */
class PluginMeta
{
    /** Push families every mode accepts. */
    public const FEATURES = [
        'inventory', 'bank', 'equipment', 'looting_bag',
        'quests', 'diaries', 'combat_achievements', 'collection_log',
        'loot', 'feed', 'screenshots', 'avatar',
        'heartbeat', 'position', 'vitals', 'status', 'hiscores',
        'announcements', 'resource_pack', 'clan_rank',
    ];

    /**
     * @return array{server_version: string, protocol: array{min: int, max: int}, min_plugin_version: ?string, recommended_plugin_version: ?string, mode: ?string, features: array<string, bool>}
     */
    public function toArray(): array
    {
        $configured = Instance::isConfigured();

        return [
            'server_version' => (string) config('runemanager.version'),
            'protocol' => [
                'min' => (int) config('runemanager.plugin.protocol.min'),
                'max' => (int) config('runemanager.plugin.protocol.max'),
            ],
            'min_plugin_version' => SemanticVersion::normalize(config('runemanager.plugin.min_version')),
            'recommended_plugin_version' => SemanticVersion::normalize(config('runemanager.plugin.recommended_version')),
            'mode' => $configured ? Instance::mode() : null,
            'features' => array_fill_keys(self::FEATURES, true) + [
                'group_bank' => Instance::isGroup(),
                'clan_roster' => Instance::isClan(),
            ],
        ];
    }
}

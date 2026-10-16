<?php

use App\Helpers\SettingHelper;
use App\Http\Middleware\EnsurePluginCompatible;
use App\Models\User;
use App\Services\Plugin\PluginMeta;
use App\Support\Instance;
use Laravel\Sanctum\Sanctum;

function contractHeaders(?string $version = null, ?string $protocol = null): array
{
    return array_filter([
        'Accept' => 'application/json',
        EnsurePluginCompatible::VERSION_HEADER => $version,
        EnsurePluginCompatible::PROTOCOL_HEADER => $protocol,
    ], fn ($value) => $value !== null);
}

it('serves the meta to anyone, cacheable, in the contract shape', function () {
    config([
        'runemanager.version' => '1.2.0',
        'runemanager.plugin.min_version' => '1.1.0',
        'runemanager.plugin.recommended_version' => '1.3.0-rc.1',
    ]);
    SettingHelper::setSetting('instance_configured', true, 'bool');
    SettingHelper::setSetting('instance_mode', Instance::MODE_CLAN, 'string');

    $response = $this->getJson('/api/plugin/meta')
        ->assertOk()
        ->assertExactJson([
            'server_version' => '1.2.0',
            'protocol' => ['min' => 1, 'max' => 1],
            'min_plugin_version' => '1.1.0',
            'recommended_plugin_version' => '1.3.0',
            'mode' => 'clan',
            'features' => array_fill_keys(PluginMeta::FEATURES, true) + ['group_bank' => false, 'clan_roster' => true],
        ]);

    expect($response->headers->get('Cache-Control'))->toContain('public')->toContain('max-age=300')
        ->and(route('api.plugin.meta', absolute: false))->toBe('/api/plugin/meta');
});

it('never sets a cookie on the publicly cacheable meta, even for a browser on the site', function () {
    $this->getJson('/api/plugin/meta', ['Origin' => 'http://localhost', 'Referer' => 'http://localhost/'])
        ->assertOk()
        ->assertHeaderMissing('Set-Cookie');
});

it('derives the mode-only features from the instance mode', function (string $mode, bool $groupBank, bool $clanRoster) {
    SettingHelper::setSetting('instance_configured', true, 'bool');
    SettingHelper::setSetting('instance_mode', $mode, 'string');

    $this->getJson('/api/plugin/meta')
        ->assertOk()
        ->assertJsonPath('mode', $mode)
        ->assertJsonPath('features.group_bank', $groupBank)
        ->assertJsonPath('features.clan_roster', $clanRoster)
        ->assertJsonPath('features.bank', true)
        ->assertJsonPath('features.clan_rank', true);
})->with([
    [Instance::MODE_CLAN, false, true],
    [Instance::MODE_GROUP, true, false],
    [Instance::MODE_CASUAL, false, false],
]);

it('reports no mode before setup, and no unset or unparseable plugin version', function () {
    SettingHelper::setSetting('instance_configured', false, 'bool');
    config(['runemanager.plugin.min_version' => null, 'runemanager.plugin.recommended_version' => 'nonsense']);

    $this->getJson('/api/plugin/meta')
        ->assertOk()
        ->assertJsonPath('mode', null)
        ->assertJsonPath('min_plugin_version', null)
        ->assertJsonPath('recommended_plugin_version', null);
});

it('never refuses the meta, whatever the plugin sends', function () {
    config(['runemanager.plugin.min_version' => '2.0.0']);

    $this->getJson('/api/plugin/meta', contractHeaders('1.0.0', '0'))->assertOk();
    $this->getJson('/api/plugin/meta', contractHeaders('1.0.0', '99'))->assertOk();
});

it('refuses a request without valid version headers, on every route but the meta', function (?string $version, ?string $protocol) {
    $this->flushHeaders();
    Sanctum::actingAs(User::factory()->create());

    $this->getJson('/api/me', contractHeaders($version, $protocol))
        ->assertStatus(426)
        ->assertHeader(EnsurePluginCompatible::REASON_HEADER, EnsurePluginCompatible::PLUGIN_OUTDATED)
        ->assertJsonPath('error', 'upgrade_required')
        ->assertJsonPath('min_plugin_version', '1.0.0')
        ->assertJsonPath('message', fn (string $message) => str_contains($message, '1.0.0'));
    $this->postJson('/api/login', ['email' => 'a@b.c', 'password' => 'x'], contractHeaders($version, $protocol))->assertStatus(426);
    $this->getJson('/api/plugin/meta', contractHeaders($version, $protocol))->assertOk();
})->with([
    'no headers' => [null, null],
    'no protocol' => ['1.0.0', null],
    'no version' => [null, '1'],
    'protocol not an integer' => ['1.0.0', 'abc'],
    'protocol not a whole number' => ['1.0.0', '1.5'],
    'unparseable version' => ['not-a-version', '1'],
]);

it('lets a request with valid version headers through', function () {
    $this->flushHeaders();
    Sanctum::actingAs(User::factory()->create());

    $this->getJson('/api/me', contractHeaders('1.0.0', '1'))->assertOk();
    $this->getJson('/api/me', contractHeaders('v1.2.0-beta.1', '1'))->assertOk();
});

it('refuses a protocol outside the accepted range with the right reason', function (string $protocol, string $reason) {
    config(['runemanager.plugin.protocol' => ['min' => 2, 'max' => 3], 'runemanager.plugin.min_version' => '1.1.0']);
    Sanctum::actingAs(User::factory()->create());

    $this->getJson('/api/me', contractHeaders('1.5.0', $protocol))
        ->assertStatus(426)
        ->assertHeader(EnsurePluginCompatible::REASON_HEADER, $reason)
        ->assertJsonPath('error', 'upgrade_required')
        ->assertJsonPath('min_plugin_version', '1.1.0')
        ->assertJsonPath('protocol', ['min' => 2, 'max' => 3])
        ->assertJsonStructure(['message']);
})->with([
    'below min' => ['1', EnsurePluginCompatible::PLUGIN_OUTDATED],
    'above max' => ['4', EnsurePluginCompatible::SERVER_OUTDATED],
]);

it('enforces the minimum plugin version on the reported version', function () {
    config(['runemanager.plugin.min_version' => '1.4.0']);
    Sanctum::actingAs(User::factory()->create());

    $this->getJson('/api/me', contractHeaders('1.3.9', '1'))
        ->assertStatus(426)
        ->assertHeader(EnsurePluginCompatible::REASON_HEADER, EnsurePluginCompatible::PLUGIN_OUTDATED)
        ->assertJsonPath('min_plugin_version', '1.4.0');
    $this->putJson('/api/plugin/heartbeat', [], contractHeaders('1.3.9', '1'))->assertStatus(426);

    $this->getJson('/api/me', contractHeaders('1.4.0', '1'))->assertOk();
    $this->getJson('/api/me', contractHeaders('1.10.0-beta', '1'))->assertOk();
});

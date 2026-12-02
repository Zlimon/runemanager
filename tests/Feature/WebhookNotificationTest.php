<?php

use App\Helpers\SettingHelper;
use App\Jobs\DeliverWebhook;
use App\Models\Announcement;
use App\Models\CalendarEvent;
use App\Rules\DiscordWebhookUrl;
use App\Services\Webhooks\WebhookPayload;
use App\Support\Instance;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;

const HOOK = 'https://discord.com/api/webhooks/123/abc';

it('forwards a new announcement to the configured webhook', function () {
    Bus::fake([DeliverWebhook::class]);
    SettingHelper::setSetting('webhook_url', HOOK);

    $this->actingAs(adminUser())
        ->post(route('announcements.store'), ['title' => 'Big news', 'body' => 'Something happened'])
        ->assertRedirect();

    Bus::assertDispatched(fn (DeliverWebhook $job) => $job->url === HOOK && $job->context === 'announcement');
});

it('does not forward an announcement when no webhook is configured', function () {
    Bus::fake([DeliverWebhook::class]);

    $this->actingAs(adminUser())
        ->post(route('announcements.store'), ['title' => 'Quiet news', 'body' => 'No webhook'])
        ->assertRedirect();

    Bus::assertNotDispatched(DeliverWebhook::class);
});

it('forwards a new calendar event to the configured webhook', function () {
    Bus::fake([DeliverWebhook::class]);
    SettingHelper::setSetting('webhook_url', HOOK);

    $this->actingAs(adminUser())
        ->post(route('calendar.store'), [
            'title' => 'Raid night',
            'event_type' => 'pvm_mass',
            'starts_at' => now()->addDay()->toDateTimeString(),
        ])
        ->assertRedirect();

    Bus::assertDispatched(fn (DeliverWebhook $job) => $job->url === HOOK && $job->context === 'calendar');
});

it('saves the webhook URL from the admin integrations form', function () {
    $this->actingAs(adminUser())
        ->put(route('admin.integrations.update'), ['webhook_url' => HOOK])
        ->assertRedirect();

    expect(Instance::webhookUrl())->toBe(HOOK);
});

it('rejects an invalid webhook URL', function () {
    $this->actingAs(adminUser())
        ->putJson(route('admin.integrations.update'), ['webhook_url' => 'not-a-url'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('webhook_url');
});

it('builds Discord embeds for announcements and calendar events', function () {
    $announcement = Announcement::factory()->create(['title' => 'Server up', 'body' => 'Back online']);
    $payload = WebhookPayload::forAnnouncement($announcement);
    expect($payload['embeds'][0]['title'])->toContain('Server up')
        ->and($payload['embeds'][0]['description'])->toContain('Back online');

    $event = CalendarEvent::factory()->create(['title' => 'Raid night']);
    $calendarPayload = WebhookPayload::forCalendarEvent($event);
    expect($calendarPayload['embeds'][0]['title'])->toBe('Raid night');
});

it('accepts only https Discord webhook URLs', function (string $url, bool $valid) {
    expect(DiscordWebhookUrl::passes($url))->toBe($valid);
})->with([
    'discord.com' => ['https://discord.com/api/webhooks/123/abc-DEF_1', true],
    'discordapp.com' => ['https://discordapp.com/api/webhooks/123/abc', true],
    'ptb' => ['https://ptb.discord.com/api/webhooks/123/abc', true],
    'canary' => ['https://canary.discord.com/api/v10/webhooks/123/abc', true],
    'metadata service' => ['http://169.254.169.254/latest/meta-data/', false],
    'plain http' => ['http://discord.com/api/webhooks/123/abc', false],
    'other host' => ['https://example.com/api/webhooks/123/abc', false],
    'lookalike host' => ['https://discord.com.evil.test/api/webhooks/123/abc', false],
    'userinfo trick' => ['https://discord.com@169.254.169.254/api/webhooks/123/abc', false],
    'explicit port' => ['https://discord.com:8443/api/webhooks/123/abc', false],
    'other path' => ['https://discord.com/api/users/@me', false],
    'internal ip' => ['https://10.0.0.5/api/webhooks/123/abc', false],
]);

it('rejects a non-Discord webhook URL from the integrations form', function () {
    $this->actingAs(adminUser())
        ->putJson(route('admin.integrations.update'), ['webhook_url' => 'http://169.254.169.254/latest/meta-data/'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('webhook_url');

    expect(Instance::webhookUrl())->toBeNull();
});

it('posts to a Discord webhook without following redirects', function () {
    Http::fake([
        'discord.com/*' => Http::response('', 302, ['Location' => 'http://169.254.169.254/latest/meta-data/']),
        '*' => Http::response('internal'),
    ]);

    (new DeliverWebhook(HOOK, ['content' => 'hi']))->handle();

    Http::assertSentCount(1);
    Http::assertSent(fn ($request) => $request->url() === HOOK);
});

it('refuses to deliver to a stored URL that is not a Discord webhook', function () {
    Http::fake();

    (new DeliverWebhook('http://169.254.169.254/latest/meta-data/', ['content' => 'hi']))->handle();

    Http::assertNothingSent();
});

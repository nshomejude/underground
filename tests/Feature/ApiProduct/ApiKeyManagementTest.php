<?php

declare(strict_types=1);

namespace Tests\Feature\ApiProduct;

use App\Models\IdentityVerification;
use App\Models\User;
use Domain\Verification\Events\IdentityVerified;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Infrastructure\ApiProduct\Models\WebhookDelivery;
use Infrastructure\ApiProduct\Models\WebhookEndpoint;

final class ApiKeyManagementTest extends ApiProductTestCase
{
    public function test_guests_are_sent_to_login_and_non_members_back_to_the_dashboard(): void
    {
        $this->get(route('account.api'))->assertRedirect('/login');

        $this->actingAs(User::factory()->create(['email_verified_at' => now()]))->get(route('account.api'))
            ->assertRedirect(route('account.show'));
    }

    public function test_the_page_lists_only_scopes_the_tier_allows_and_is_in_the_member_menu(): void
    {
        $affiliate = $this->approved('Affiliate', 'micro-small-enterprise');

        $this->actingAs($affiliate)->get(route('account.api'))
            ->assertOk()
            ->assertSee('verification:read')
            ->assertDontSee('connections:write')
            ->assertSee(route('account.api'), false);
    }

    public function test_creating_a_key_shows_the_secret_once_and_stores_only_a_hash(): void
    {
        $user = $this->approved();

        $response = $this->actingAs($user)->post(route('account.api.keys.store'), ['name' => 'ERP', 'scopes' => ['verification:read', 'directory:read']]);
        $response->assertRedirect(route('account.api'));

        $page = $this->actingAs($user)->get(route('account.api'));
        $page->assertOk()->assertSee('ERP')->assertSee('shown only once');
        $plain = $this->secretFrom($page->getContent());
        $this->assertMatchesRegularExpression('/^\d+\|[A-Za-z0-9_]{40,}$/', $plain);

        // Gone on the next view; the database holds a hash, not the secret.
        $this->actingAs($user)->get(route('account.api'))->assertOk()->assertDontSee($plain);
        $stored = (string) DB::table('personal_access_tokens')->value('token');
        $this->assertSame(hash('sha256', explode('|', $plain)[1]), $stored);
        $this->assertStringNotContainsString($plain, json_encode(DB::table('personal_access_tokens')->get()->all()));

        // The new key works against the API with exactly the chosen scopes.
        $this->api($plain)->getJson('/api/v1/verification/status')->assertOk();
        $this->assertSame(['verification:read', 'directory:read'], $user->tokens()->sole()->abilities);
    }

    public function test_scopes_are_capped_by_tier_and_must_exist(): void
    {
        $affiliate = $this->approved('Affiliate', 'micro-small-enterprise');

        $this->actingAs($affiliate)->post(route('account.api.keys.store'), ['name' => 'Vote bot', 'scopes' => ['connections:write']])
            ->assertSessionHasErrors('scopes');
        $this->actingAs($affiliate)->post(route('account.api.keys.store'), ['name' => 'Made up', 'scopes' => ['admin:everything']])
            ->assertSessionHasErrors('scopes');
        $this->actingAs($affiliate)->post(route('account.api.keys.store'), ['name' => 'Empty', 'scopes' => []])
            ->assertSessionHasErrors('scopes');
        $this->assertSame(0, $affiliate->tokens()->count());

        $partner = $this->approved('Partner');
        IdentityVerification::factory()->approved()->create(['user_id' => $partner->id]); // voting needs a verified identity
        $this->actingAs($partner)->post(route('account.api.keys.store'), ['name' => 'Voter', 'scopes' => ['motions:vote']])->assertSessionHasNoErrors();
    }

    public function test_the_number_of_keys_is_capped(): void
    {
        config(['api.max_keys_per_member' => 1]);
        $user = $this->approved();

        $this->actingAs($user)->post(route('account.api.keys.store'), ['name' => 'One', 'scopes' => ['verification:read']])->assertSessionHasNoErrors();
        $this->actingAs($user)->post(route('account.api.keys.store'), ['name' => 'Two', 'scopes' => ['verification:read']])->assertSessionHasErrors('name');
        $this->assertSame(1, $user->tokens()->count());
    }

    public function test_rotating_replaces_the_secret_and_keeps_name_and_scopes(): void
    {
        $user = $this->approved();
        $old = $user->createToken('Pipeline', ['verification:read']);

        $this->actingAs($user)->post(route('account.api.keys.rotate', $old->accessToken->id))->assertRedirect(route('account.api'));
        $new = $this->secretFrom($this->actingAs($user)->get(route('account.api'))->getContent());

        $this->api($old->plainTextToken)->getJson('/api/v1/verification/status')->assertUnauthorized();
        $this->api($new)->getJson('/api/v1/verification/status')->assertOk();
        $key = $user->tokens()->sole();
        $this->assertSame('Pipeline', $key->name);
        $this->assertSame(['verification:read'], $key->abilities);
        $this->assertNotSame($old->accessToken->id, $key->id);
    }

    public function test_new_keys_expire_after_the_default_ttl(): void
    {
        $user = $this->approved();

        $this->actingAs($user)->post(route('account.api.keys.store'), ['name' => 'ERP', 'scopes' => ['verification:read']])
            ->assertRedirect(route('account.api'));

        $expiresAt = $user->tokens()->sole()->expires_at;
        $this->assertNotNull($expiresAt);
        $this->assertEqualsWithDelta(now()->addDays(365)->getTimestamp(), $expiresAt->getTimestamp(), 60);
    }

    public function test_a_rotated_key_gets_a_fresh_ttl(): void
    {
        $user = $this->approved();
        $old = $user->createToken('Pipeline', ['verification:read'], now()->addDays(3));

        $this->actingAs($user)->post(route('account.api.keys.rotate', $old->accessToken->id))->assertRedirect(route('account.api'));

        $this->assertEqualsWithDelta(now()->addDays(365)->getTimestamp(), $user->tokens()->sole()->expires_at->getTimestamp(), 60);
    }

    public function test_revoking_stops_the_key_working(): void
    {
        $user = $this->approved();
        $key = $user->createToken('Temp', ['verification:read']);
        $this->api($key->plainTextToken)->getJson('/api/v1/verification/status')->assertOk();

        $this->actingAs($user)->delete(route('account.api.keys.revoke', $key->accessToken->id))->assertRedirect(route('account.api'));

        $this->api($key->plainTextToken)->getJson('/api/v1/verification/status')->assertUnauthorized();
        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_members_cannot_touch_each_others_keys(): void
    {
        $owner = $this->approved('Owner');
        $intruder = $this->approved('Intruder');
        $key = $owner->createToken('Private', ['verification:read']);

        $this->actingAs($intruder)->delete(route('account.api.keys.revoke', $key->accessToken->id))->assertNotFound();
        $this->actingAs($intruder)->post(route('account.api.keys.rotate', $key->accessToken->id))->assertNotFound();
        $this->assertSame(1, $owner->tokens()->count());
    }

    public function test_usage_page_shows_quota_and_endpoints(): void
    {
        config(['api.monthly_quota.3' => 50]);
        $user = $this->approved();
        $token = $this->token($user);
        $this->api($token)->getJson('/api/v1/verification/status')->assertOk();
        $this->api($token)->getJson('/api/v1/verification/status')->assertOk();

        $this->actingAs($user)->get(route('account.api.usage'))
            ->assertOk()
            ->assertSee('2</b> of 50 requests used', false)
            ->assertSee('/api/v1/verification/status')
            ->assertSee('test key');
    }

    public function test_webhook_endpoints_can_be_added_edited_rotated_and_removed(): void
    {
        $user = $this->approved();
        $event = 'verification.identity.verified.v1';

        $this->actingAs($user)->post(route('account.api.webhooks.store'), ['url' => 'https://hooks.example.com/in', 'events' => [$event], 'description' => 'CRM'])
            ->assertRedirect();
        $endpoint = WebhookEndpoint::query()->sole();
        $secret = $this->secretFrom($this->actingAs($user)->get(route('account.api.webhooks.show', $endpoint->id))->assertOk()->assertSee('CRM')->getContent());
        $this->assertSame($endpoint->secret, $secret);
        $this->actingAs($user)->get(route('account.api.webhooks.show', $endpoint->id))->assertDontSee($secret);

        $this->actingAs($user)->patch(route('account.api.webhooks.update', $endpoint->id), ['active' => '0', 'url' => 'https://hooks.example.com/v2'])->assertRedirect();
        $endpoint->refresh();
        $this->assertFalse($endpoint->active);
        $this->assertSame('https://hooks.example.com/v2', $endpoint->url);

        $this->actingAs($user)->post(route('account.api.webhooks.secret', $endpoint->id))->assertRedirect();
        $this->assertNotSame($secret, $endpoint->refresh()->secret);

        $this->actingAs($user)->get(route('account.api.webhooks'))->assertOk()->assertSee('CRM');
        $this->actingAs($user)->delete(route('account.api.webhooks.destroy', $endpoint->id))->assertRedirect(route('account.api.webhooks'));
        $this->assertSame(0, WebhookEndpoint::query()->count());
    }

    public function test_webhook_forms_refuse_private_targets_and_foreign_events(): void
    {
        $user = $this->approved();
        $event = 'verification.identity.verified.v1';

        $this->actingAs($user)->post(route('account.api.webhooks.store'), ['url' => 'https://internal.example.com/in', 'events' => [$event]])->assertSessionHasErrors('url');
        $this->actingAs($user)->post(route('account.api.webhooks.store'), ['url' => 'https://192.168.0.5/in', 'events' => [$event]])->assertSessionHasErrors('url');
        $this->actingAs($user)->post(route('account.api.webhooks.store'), ['url' => 'https://hooks.example.com/in', 'events' => ['messaging.message.sent.v1']])->assertSessionHasErrors('events');
        $this->assertSame(0, WebhookEndpoint::query()->count());
    }

    public function test_the_delivery_log_is_visible_and_replayable_but_only_to_the_owner(): void
    {
        Http::fake(['hooks.example.com/*' => Http::response('ok', 200)]);
        $user = $this->approved();
        $this->actingAs($user)->post(route('account.api.webhooks.store'), ['url' => 'https://hooks.example.com/in', 'events' => ['verification.identity.verified.v1']]);
        $endpoint = WebhookEndpoint::query()->sole();
        event($this->published(new IdentityVerified(11, $user->id, 1, '2028-10-02T00:00:00+00:00')));
        $delivery = WebhookDelivery::query()->sole();

        $this->actingAs($user)->get(route('account.api.webhooks.show', $endpoint->id))
            ->assertOk()->assertSee('verification.identity.verified.v1')->assertSee('Delivered')->assertSee($delivery->event_uuid);

        $this->actingAs($user)->post(route('account.api.webhooks.replay', [$endpoint->id, $delivery->id]))->assertRedirect();
        Http::assertSentCount(2);

        $intruder = $this->approved('Intruder');
        $this->actingAs($intruder)->get(route('account.api.webhooks.show', $endpoint->id))->assertNotFound();
        $this->actingAs($intruder)->post(route('account.api.webhooks.replay', [$endpoint->id, $delivery->id]))->assertNotFound();
        Http::assertSentCount(2);
    }

    public function test_developer_docs_render_from_the_openapi_spec(): void
    {
        $this->get(route('developers'))
            ->assertOk()
            ->assertSee('/api/v1/verification/status')
            ->assertSee('getVerificationStatus', false)
            ->assertSee('verification:read')
            ->assertSee('Retry-After')
            ->assertSee('X-FECAPME-Signature')
            ->assertSee('verification.identity.verified.v1');
    }

    private function secretFrom(string $html): string
    {
        $this->assertTrue((bool) preg_match('#<code id="ap-secret-value">([^<]+)</code>#', $html, $m), 'the one-time secret panel is shown');

        return trim(html_entity_decode($m[1]));
    }
}

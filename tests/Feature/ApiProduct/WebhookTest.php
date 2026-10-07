<?php

declare(strict_types=1);

namespace Tests\Feature\ApiProduct;

use App\Models\User;
use Application\ApiProduct\Commands\RegisterWebhookEndpoint;
use Application\ApiProduct\Commands\ReplayWebhookDelivery;
use Application\ApiProduct\IssuedSecret;
use Domain\ApiProduct\Exceptions\ApiProductException;
use Domain\ApiProduct\Exceptions\UnsafeWebhookUrl;
use Domain\ApiProduct\Webhooks\WebhookSignature;
use Domain\Verification\Events\CompanyVerified;
use Domain\Verification\Events\IdentityVerified;
use Domain\Verification\Events\VerificationRejected;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Infrastructure\ApiProduct\Models\WebhookDelivery;
use Infrastructure\ApiProduct\Models\WebhookEndpoint;
use Infrastructure\ApiProduct\Webhooks\DeliverWebhook;
use Infrastructure\ApiProduct\Webhooks\FanOutWebhooks;
use Infrastructure\ApiProduct\Webhooks\WebhookSender;
use Shared\Bus\CommandBus;

final class WebhookTest extends ApiProductTestCase
{
    private const EVENT = 'verification.identity.verified.v1';

    /** @param  list<string>  $events */
    private function register(User $user, string $url = 'https://hooks.example.com/in', array $events = [self::EVENT]): IssuedSecret
    {
        return $this->app->make(CommandBus::class)->dispatch(new RegisterWebhookEndpoint($user->id, $url, $events));
    }

    private function identityVerified(User $member, int $verificationId = 5): IdentityVerified
    {
        return new IdentityVerified($verificationId, $member->id, 1, '2028-10-02T00:00:00+00:00');
    }

    private function publish(object $event): void
    {
        event($this->published($event));
    }

    public function test_a_subscribed_member_receives_a_signed_delivery_carrying_the_event_uuid(): void
    {
        Http::fake(['hooks.example.com/*' => Http::response('ok', 200)]);
        $member = $this->approved();
        $secret = $this->register($member);
        $event = $this->identityVerified($member);

        $this->publish($event);

        Http::assertSentCount(1);
        Http::assertSent(function (Request $request) use ($secret, $event, $member): bool {
            $body = json_decode($request->body(), true);

            return $request->url() === 'https://hooks.example.com/in'
                && $request->method() === 'POST'
                && WebhookSignature::verify($secret->plainText, $request->header('X-FECAPME-Signature')[0], $request->body())
                && $request->header('X-FECAPME-Event-Id')[0] === $event->uuid()
                && $request->header('X-FECAPME-Event')[0] === self::EVENT
                && $body['id'] === $event->uuid()
                && $body['type'] === self::EVENT
                && $body['data']['member_id'] === $member->id
                && ! array_key_exists('secret', $body);
        });

        $delivery = WebhookDelivery::query()->sole();
        $this->assertSame('delivered', $delivery->status);
        $this->assertSame(1, $delivery->attempts);
        $this->assertSame(200, $delivery->last_status_code);
        $this->assertNotNull($delivery->delivered_at);
    }

    public function test_legacy_x_underground_headers_are_sent_only_while_enabled(): void
    {
        Http::fake(['hooks.example.com/*' => Http::response('ok', 200)]);
        $member = $this->approved();
        $this->register($member);

        $this->publish($this->identityVerified($member));

        Http::assertSent(fn (Request $request): bool => $request->hasHeader('X-Underground-Signature')
            && $request->header('X-Underground-Signature') === $request->header('X-FECAPME-Signature')
            && $request->header('X-Underground-Event-Id') === $request->header('X-FECAPME-Event-Id'));

        config(['api.webhooks.legacy_headers' => false]);
        Http::fake(['hooks.example.com/*' => Http::response('ok', 200)]);
        $this->publish($this->identityVerified($member, 2));

        Http::assertSent(fn (Request $request): bool => $request->hasHeader('X-FECAPME-Signature')
            && ! $request->hasHeader('X-Underground-Signature'));
    }

    public function test_the_secret_is_stored_encrypted_and_never_serialised(): void
    {
        $member = $this->approved();
        $secret = $this->register($member);

        $raw = DB::table('webhook_endpoints')->value('secret');
        $this->assertStringNotContainsString($secret->plainText, (string) $raw);
        $this->assertSame($secret->plainText, WebhookEndpoint::query()->sole()->secret);
        $this->assertArrayNotHasKey('secret', WebhookEndpoint::query()->sole()->toArray());
    }

    public function test_member_scoped_events_go_only_to_their_owner(): void
    {
        Http::fake();
        $a = $this->approved('Member A');
        $b = $this->approved('Member B', 'standard-company');
        $this->register($a, 'https://a.example.com/in');
        $this->register($b, 'https://b.example.com/in');

        $this->publish($this->identityVerified($a));

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $r) => $r->url() === 'https://a.example.com/in');
        $this->assertSame(1, WebhookDelivery::query()->count());
    }

    public function test_only_subscribed_active_endpoints_are_called(): void
    {
        Http::fake();
        $member = $this->approved();
        $this->register($member, 'https://other.example.com/in', ['verification.rejected.v1']);
        $paused = $this->register($member, 'https://paused.example.com/in');
        WebhookEndpoint::query()->whereKey($paused->id)->update(['active' => false]);

        $this->publish($this->identityVerified($member));
        $this->publish(new CompanyVerified(7, $member->id, 1, '2028-10-02T00:00:00+00:00'));

        Http::assertNothingSent();
        $this->assertSame(0, WebhookDelivery::query()->count());

        $this->publish(new VerificationRejected('identity', 8, $member->id, 1, 'unreadable'));
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $r) => $r->url() === 'https://other.example.com/in');
    }

    public function test_a_member_who_is_not_entitled_receives_nothing_even_with_a_subscription_row(): void
    {
        Http::fake();
        $outsider = User::factory()->create(['email_verified_at' => now()]); // no approved membership: no scopes
        WebhookEndpoint::query()->create(['user_id' => $outsider->id, 'url' => 'https://hooks.example.com/in', 'secret' => 'whsec_x', 'events' => [self::EVENT], 'active' => true]);

        $this->publish($this->identityVerified($outsider));

        Http::assertNothingSent();
        $this->assertSame(0, WebhookDelivery::query()->count());
    }

    public function test_redelivery_of_the_same_outbox_event_creates_no_second_delivery(): void
    {
        Http::fake();
        $member = $this->approved();
        $this->register($member);
        $event = $this->identityVerified($member);

        $this->publish($event);
        $this->publish($event);

        $this->assertSame(1, WebhookDelivery::query()->count());
        Http::assertSentCount(1);
    }

    public function test_failures_are_retried_with_exponential_backoff_then_given_up(): void
    {
        Queue::fake();
        Http::fake(['hooks.example.com/*' => Http::response('nope', 500)]);
        $member = $this->approved();
        $this->register($member);

        app(FanOutWebhooks::class)->handle($this->published($this->identityVerified($member)));
        Queue::assertPushed(DeliverWebhook::class, 1);

        $delivery = WebhookDelivery::query()->sole();
        $sender = app(WebhookSender::class);
        $expected = [60, 300, 1800, 7200, 21600];

        foreach ($expected as $i => $delay) {
            $sender->attempt($delivery->refresh());
            $delivery->refresh();
            $this->assertSame('retrying', $delivery->status);
            $this->assertSame($i + 1, $delivery->attempts);
            $this->assertSame(500, $delivery->last_status_code);
            $this->assertEqualsWithDelta(now()->addSeconds($delay)->timestamp, $delivery->next_attempt_at->timestamp, 5);
        }

        $delays = Queue::pushed(DeliverWebhook::class)->skip(1)->map(fn ($job) => $job->delay)->values()->all();
        $this->assertSame($expected, $delays);

        $sender->attempt($delivery->refresh());
        $delivery->refresh();
        $this->assertSame('failed', $delivery->status);
        $this->assertSame(6, $delivery->attempts);
        $this->assertNull($delivery->next_attempt_at);
        Queue::assertPushed(DeliverWebhook::class, 6); // the initial dispatch + 5 retries, nothing after giving up
    }

    public function test_connection_errors_count_as_failures(): void
    {
        Queue::fake();
        Http::fake(fn () => throw new ConnectionException('timeout'));
        $member = $this->approved();
        $this->register($member);
        app(FanOutWebhooks::class)->handle($this->published($this->identityVerified($member)));

        app(WebhookSender::class)->attempt(WebhookDelivery::query()->sole());

        $delivery = WebhookDelivery::query()->sole();
        $this->assertSame('retrying', $delivery->status);
        $this->assertNull($delivery->last_status_code);
        $this->assertStringContainsString('timeout', (string) $delivery->last_error);
    }

    public function test_a_later_success_stops_the_retries(): void
    {
        Queue::fake();
        Http::fake(['hooks.example.com/*' => Http::sequence()->push('', 503)->push('ok', 200)]);
        $member = $this->approved();
        $this->register($member);
        app(FanOutWebhooks::class)->handle($this->published($this->identityVerified($member)));
        $delivery = WebhookDelivery::query()->sole();

        $sender = app(WebhookSender::class);
        $sender->attempt($delivery);
        $sender->attempt($delivery->refresh());
        $sender->attempt($delivery->refresh()); // already delivered: must not send again

        $delivery->refresh();
        $this->assertSame('delivered', $delivery->status);
        $this->assertSame(2, $delivery->attempts);
        Http::assertSentCount(2);
    }

    public function test_targets_are_checked_again_at_send_time_and_unsafe_ones_fail_without_a_request(): void
    {
        Queue::fake();
        Http::fake();
        $member = $this->approved();
        $secret = $this->register($member);
        app(FanOutWebhooks::class)->handle($this->published($this->identityVerified($member)));
        // DNS now points at an internal address (rebinding after registration).
        WebhookEndpoint::query()->whereKey($secret->id)->update(['url' => 'https://internal.example.com/in']);

        app(WebhookSender::class)->attempt(WebhookDelivery::query()->sole());

        Http::assertNothingSent();
        $delivery = WebhookDelivery::query()->sole();
        $this->assertSame('failed', $delivery->status, 'unsafe targets are not retried');
        $this->assertStringContainsString('public host', (string) $delivery->last_error);
    }

    public function test_manual_replay_resends_a_failed_delivery(): void
    {
        Queue::fake();
        Http::fake(['hooks.example.com/*' => Http::sequence()->push('', 500)->push('ok', 200)]);
        $member = $this->approved();
        $this->register($member);
        app(FanOutWebhooks::class)->handle($this->published($this->identityVerified($member)));
        $delivery = WebhookDelivery::query()->sole();
        $delivery->forceFill(['attempts' => 5])->save();
        app(WebhookSender::class)->attempt($delivery);
        $this->assertSame('failed', $delivery->refresh()->status);

        Queue::fake(); // reset, then replay and run the queued attempt
        $this->app->make(CommandBus::class)->dispatch(new ReplayWebhookDelivery($member->id, $delivery->id));
        Queue::assertPushed(DeliverWebhook::class);
        $this->assertSame('pending', $delivery->refresh()->status);
        $this->assertSame(0, $delivery->attempts);

        app(WebhookSender::class)->attempt($delivery);
        $this->assertSame('delivered', $delivery->refresh()->status);
    }

    public function test_members_cannot_replay_someone_elses_delivery(): void
    {
        Queue::fake();
        $owner = $this->approved('Owner');
        $this->register($owner);
        app(FanOutWebhooks::class)->handle($this->published($this->identityVerified($owner)));
        $delivery = WebhookDelivery::query()->sole();

        $this->expectException(ApiProductException::class);
        $this->app->make(CommandBus::class)->dispatch(new ReplayWebhookDelivery($this->approved('Intruder')->id, $delivery->id));
    }

    public function test_registration_rejects_private_targets_and_unknown_or_unentitled_events(): void
    {
        $member = $this->approved();

        foreach (['https://internal.example.com/in', 'https://127.0.0.1/in', 'https://169.254.169.254/in', 'https://localhost/in'] as $url) {
            try {
                $this->register($member, $url);
                $this->fail("{$url} should have been refused");
            } catch (UnsafeWebhookUrl) {
                $this->assertTrue(true);
            }
        }

        $this->expectException(ApiProductException::class);
        $this->register($member, 'https://hooks.example.com/in', ['network.connection.accepted.v1']);
    }

    public function test_https_is_required_when_configured_as_in_production(): void
    {
        $member = $this->approved();
        $this->register($member, 'http://hooks.example.com/in'); // allowed in test/local

        config(['api.webhooks.require_https' => true]);
        $this->expectException(UnsafeWebhookUrl::class);
        $this->register($member, 'http://hooks.example.com/other');
    }

    public function test_the_endpoint_count_is_capped(): void
    {
        config(['api.webhooks.max_endpoints_per_member' => 1]);
        $member = $this->approved();
        $this->register($member);

        $this->expectException(ApiProductException::class);
        $this->register($member, 'https://second.example.com/in');
    }
}

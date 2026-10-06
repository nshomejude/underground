<?php

declare(strict_types=1);

namespace Tests\Feature\Verification;

use App\Models\IdentityVerification;
use App\Models\User;
use Application\Verification\Commands\ApproveVerification;
use Domain\Verification\VerificationKind;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use RuntimeException;
use Shared\Bus\CommandBus;
use Tests\TestCase;

/** The decision email goes out only once the decision is committed. */
final class DecisionNotificationAfterCommitTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<string> channels the decision notification was actually sent on */
    private array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();
        Event::listen(NotificationSent::class, function (NotificationSent $e): void {
            $this->sent[] = $e->channel;
        });
    }

    public function test_no_mail_when_the_surrounding_transaction_rolls_back(): void
    {
        $row = IdentityVerification::factory()->submitted()->create();
        $admin = User::factory()->create(['is_admin' => true]);

        try {
            DB::transaction(function () use ($row, $admin): void {
                $this->app->make(CommandBus::class)->dispatch(new ApproveVerification(VerificationKind::Identity, $row->id, $admin->id));

                throw new RuntimeException('roll back');
            });
        } catch (RuntimeException) {
        }

        $this->assertSame([], $this->sent);
        $this->assertSame('submitted', $row->refresh()->status);
    }

    public function test_mail_goes_out_after_a_committed_decision(): void
    {
        $row = IdentityVerification::factory()->submitted()->create();

        $this->app->make(CommandBus::class)->dispatch(new ApproveVerification(VerificationKind::Identity, $row->id, User::factory()->create(['is_admin' => true])->id));

        $this->assertSame(1, DB::table('notifications')->where('notifiable_id', $row->user_id)->count());
        $this->assertEqualsCanonicalizing(['mail', 'database'], $this->sent);
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Documents;

use App\Mail\WelcomeMail;
use App\Models\Connection;
use App\Models\Motion;
use App\Models\PlanChangeRequest;
use App\Models\User;
use App\Notifications;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\File;
use Infrastructure\Governance\Proposals\ProposalNotification;
use Infrastructure\Investment\Notifications\FinancialReportDue;
use Infrastructure\Notifications\Dues\DuesReminderNotification;
use Infrastructure\Notifications\Fees\PrintRequestUpdated;
use Infrastructure\Persistence\Eloquent\Dues\DuesInvoiceRecord;
use Infrastructure\Persistence\Eloquent\Fees\PrintRequestRecord;
use Tests\TestCase;

/** Every mail notification renders through the branded FECAPME email (header, gold rule, footer). */
final class NotificationRenderingTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, Notification> */
    private function notifications(): array
    {
        $connection = Connection::factory()->create();
        $motion = Motion::factory()->create();
        $plan = PlanChangeRequest::factory()->create();
        $ctx = ['reference' => 'APP-2026-0001', 'tier' => 'Gold', 'memberId' => 'FEC-0001', 'serial' => 'FEC-2026-000001'];

        $list = [
            'connection-accepted' => new Notifications\ConnectionAcceptedNotification($connection),
            'connection-requested' => new Notifications\ConnectionRequestedNotification($connection),
            'membership-approved' => new Notifications\MembershipStatusNotification('approved', $ctx),
            'membership-declined' => new Notifications\MembershipStatusNotification('declined', $ctx),
            'member-notice' => new Notifications\MemberNoticeNotification('AGM 2026', "The AGM takes place on 12 December.\n\nPlease confirm.", 'Amara'),
            'motion-closed' => new Notifications\MotionClosedNotification($motion),
            'motion-opened' => new Notifications\MotionOpenedNotification($motion),
            'motion-reminder' => new Notifications\MotionReminderNotification($motion),
            'new-message' => new Notifications\NewMessageNotification('Amara', url('/messages')),
            'password-changed' => new Notifications\PasswordChangedNotification,
            'plan-decided' => new Notifications\PlanRequestDecidedNotification($plan),
            'plan-received' => new Notifications\PlanRequestReceivedNotification($plan),
            'plan-staff' => new Notifications\PlanRequestStaffNotification($plan),
            'reset-password' => new Notifications\ResetPasswordNotification('token-123'),
            'two-factor' => new Notifications\TwoFactorChangedNotification('enabled'),
            'verification-approved' => new Notifications\VerificationDecisionNotification('identity', 'approved', ['expires' => '1 Jan 2028']),
            'verification-rejected' => new Notifications\VerificationDecisionNotification('company', 'rejected', ['reason' => 'unreadable']),
            'verification-info' => new Notifications\VerificationDecisionNotification('identity', 'info_requested', ['message' => 'Back side?']),
            'verify-email' => new Notifications\VerifyEmailNotification,
            'proposal' => new ProposalNotification('submitted', 1, 'Lower fees', 'Your proposal was submitted', 'Thanks.', url('/proposals/1')),
            'financial-report' => new FinancialReportDue(1, 'Acme SARL', 2026),
            'dues-reminder' => new DuesReminderNotification((new DuesInvoiceRecord)->forceFill([
                'id' => 1, 'number' => 'DUE-2026-0001', 'year' => 2026, 'amount_minor' => 5000000, 'currency' => 'XAF',
                'status' => 'issued', 'due_date' => now()->addMonth(), 'grace_until' => now()->addMonths(2),
            ])),
            'print-request' => new PrintRequestUpdated((new PrintRequestRecord)->forceFill([
                'id' => 1, 'document' => 'card', 'status' => 'ready', 'delivery_method' => 'pickup',
            ])),
        ];

        return $list;
    }

    public function test_every_notification_class_is_covered(): void
    {
        $classes = collect(File::allFiles(app_path('Notifications')))
            ->merge(File::allFiles(base_path('src/Infrastructure')))
            ->filter(fn ($f) => str_contains($f->getContents(), 'extends Notification')
                || str_contains($f->getContents(), 'extends VerifyEmail')
                || str_contains($f->getContents(), 'extends ResetPassword'))
            ->map(fn ($f) => $f->getFilenameWithoutExtension())
            ->unique()->values();

        $covered = collect($this->notifications())->map(fn ($n) => class_basename($n))->unique();

        $this->assertSame([], $classes->diff($covered)->values()->all(), 'Add new notifications to NotificationRenderingTest.');
    }

    public function test_every_notification_renders_the_branded_email(): void
    {
        $user = User::factory()->create(['name' => 'Amara Nkem']);
        $out = storage_path('framework/testing/emails');
        File::ensureDirectoryExists($out);

        foreach ($this->notifications() as $key => $notification) {
            $mail = $notification->toMail($user);
            $this->assertInstanceOf(MailMessage::class, $mail, $key);
            $html = (string) $mail->render();

            $this->assertStringContainsString('#003726', $html, $key.': green header');
            $this->assertStringContainsString('#CD911A', $html, $key.': gold rule');
            $this->assertStringContainsString('fecapme-emblem-128.png', $html, $key.': emblem');
            $this->assertStringContainsString(config('documents.legal_name'), $html, $key.': footer');
            $this->assertStringNotContainsString('Washington', $html, $key);
            File::put($out.'/'.$key.'.html', $html);
        }
    }

    public function test_the_welcome_mail_renders_branded(): void
    {
        $html = (new WelcomeMail(User::factory()->create()))->render();

        $this->assertStringContainsString('fecapme-emblem-128.png', $html);
    }

    public function test_emails_are_translated_in_french(): void
    {
        $this->withHeader('Accept-Language', 'fr');
        app()->setLocale('fr');
        $html = (string) (new Notifications\PasswordChangedNotification)->toMail(User::factory()->create())->render();

        $this->assertStringContainsString('Cordialement', $html);
        $this->assertStringContainsString('Fédération Camerounaise des Petites et Moyennes Entreprises', $html);
    }
}

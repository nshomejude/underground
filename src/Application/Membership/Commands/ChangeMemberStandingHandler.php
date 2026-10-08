<?php

declare(strict_types=1);

namespace Application\Membership\Commands;

use Domain\Membership\Events\MemberAdministered;
use Domain\Membership\ValueObjects\MemberStanding;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Support\Facades\DB;
use Shared\Outbox\Outbox;

/**
 * Moves an approved member between standings (see MemberStanding). Revoking
 * also revokes the member's live membership certificates, so the public
 * /verify page and the card QR code stop vouching for the membership.
 */
final class ChangeMemberStandingHandler
{
    public function __construct(private readonly Outbox $outbox) {}

    public function __invoke(ChangeMemberStanding $command): MemberStanding
    {
        $row = MemberRow::lock($command->reference);
        $from = MemberStanding::tryFrom((string) $row->standing) ?? MemberStanding::Active;

        if (! $from->canTransitionTo($command->standing)) {
            throw RuleViolation::conflict(sprintf('A %s member cannot become %s.', $from->value, $command->standing->value), 'standing');
        }

        $reason = trim($command->reason);

        if (mb_strlen($reason) < 5) {
            throw RuleViolation::invalid('A reason of at least 5 characters is required.', 'reason');
        }

        $now = now();

        DB::table('membership_applications')->where('id', $row->id)->update([
            'standing' => $command->standing->value,
            'standing_reason' => $reason,
            'standing_changed_at' => $now,
            'updated_at' => $now,
        ]);

        if ($command->standing === MemberStanding::Revoked) {
            DB::table('membership_certificates')
                ->where('application_reference', $command->reference)
                ->whereNull('revoked_at')
                ->update(['revoked_at' => $now, 'revoked_reason' => mb_substr($reason, 0, 255), 'updated_at' => $now]);
        }

        $this->outbox->record(new MemberAdministered(MemberAdministered::STANDING_CHANGED, $command->reference, (string) $command->adminId, [
            'from' => $from->value,
            'to' => $command->standing->value,
            'reason' => $reason,
        ]));

        return $command->standing;
    }
}

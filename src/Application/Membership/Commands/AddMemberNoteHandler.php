<?php

declare(strict_types=1);

namespace Application\Membership\Commands;

use Domain\Membership\Events\MemberAdministered;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Support\Facades\DB;
use Shared\Outbox\Outbox;

final class AddMemberNoteHandler
{
    public function __construct(private readonly Outbox $outbox) {}

    public function __invoke(AddMemberNote $command): int
    {
        $row = MemberRow::lock($command->reference);
        $body = trim($command->body);

        if ($body === '' || mb_strlen($body) > 5000) {
            throw RuleViolation::invalid('A note must be between 1 and 5000 characters.', 'body');
        }

        $id = (int) DB::table('member_notes')->insertGetId([
            'membership_application_id' => $row->id,
            'author_id' => $command->authorId,
            'body' => $body,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // The note body stays in member_notes; the event only points at it.
        $this->outbox->record(new MemberAdministered(MemberAdministered::NOTE_ADDED, $command->reference, (string) $command->authorId, ['note_id' => $id]));

        return $id;
    }
}

<?php

declare(strict_types=1);

namespace Application\Fees\Support;

use App\Models\User;
use Domain\Fees\Events\PrintRequestStatusChanged;
use Domain\Fees\PrintRequestStatus;
use Infrastructure\Notifications\Fees\PrintRequestUpdated;
use Infrastructure\Persistence\Eloquent\Fees\PrintRequestRecord;
use Shared\Outbox\Outbox;

/** Applies a status change: rule check, row update, history row, outbox event and member notification. */
final class PrintTransitions
{
    public function __construct(
        private readonly FeesGuard $guard,
        private readonly Outbox $outbox,
    ) {}

    /** @param array<string, mixed> $attributes */
    public function move(PrintRequestRecord $request, PrintRequestStatus $target, ?int $actorId, ?string $note = null, array $attributes = []): void
    {
        $from = PrintRequestStatus::from((string) $request->status);
        $from->assertCanBecome($target);

        $request->update(['status' => $target->value] + $attributes);
        $note = $note === null || trim($note) === '' ? null : mb_substr(trim($note), 0, 500);

        $this->guard->history('print_request', $request->id, 'status_changed', $from->value, $target->value, $actorId, $note);
        $this->outbox->record(new PrintRequestStatusChanged((string) $request->id, $actorId === null ? null : (string) $actorId, [
            'request_id' => (string) $request->id,
            'member_id' => (int) $request->user_id,
            'from' => $from->value,
            'to' => $target->value,
            'note' => $note,
        ]));

        User::query()->find($request->user_id)?->notify(new PrintRequestUpdated($request->fresh() ?? $request));
    }
}

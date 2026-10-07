<?php

declare(strict_types=1);

namespace Application\Fees\Support;

use App\Models\User;
use App\Services\MemberAccess;
use Domain\Fees\PrintDocument;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Support\Facades\DB;

/** Who may order which printed document. */
final class PrintEligibility
{
    public function __construct(private readonly MemberAccess $access) {}

    public function assert(User $user, PrintDocument $document, ?string $reference): void
    {
        if (! $this->access->isApprovedMember($user)) {
            throw RuleViolation::forbidden('Only approved members can order printed documents.');
        }

        if ($document->needsReference()) {
            $signed = $reference !== null && ctype_digit($reference) && DB::table('petition_signatures')
                ->where('petition_id', (int) $reference)
                ->where('user_id', $user->id)
                ->whereNull('revoked_at')
                ->exists();
            if (! $signed) {
                // Petitions the member did not sign do not exist as far as printing is concerned.
                throw RuleViolation::notFound('Petition certificate not found.');
            }
        }
    }

    /** @return list<array{id: string, title: string}> petitions this member can order a participation certificate for */
    public function petitionsFor(User $user): array
    {
        return DB::table('petition_signatures as s')
            ->join('petitions as p', 'p.id', '=', 's.petition_id')
            ->where('s.user_id', $user->id)->whereNull('s.revoked_at')
            ->orderByDesc('s.signed_at')
            ->get(['p.id', 'p.title'])
            ->map(static fn ($r): array => ['id' => (string) $r->id, 'title' => (string) $r->title])
            ->all();
    }
}

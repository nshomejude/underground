<?php

declare(strict_types=1);

namespace Infrastructure\Verification;

use App\Models\CompanyVerification;
use App\Models\IdentityVerification;
use App\Models\User;
use App\Models\VerificationEvent;
use Domain\Verification\Repositories\SubmissionRepository;
use Domain\Verification\VerificationKind;
use Domain\Verification\VerificationRules;
use Illuminate\Support\Collection;
use Shared\Persistence\CaseInsensitiveLike;

final class EloquentSubmissionRepository implements SubmissionRepository
{
    /** @return class-string<IdentityVerification|CompanyVerification> */
    private function model(VerificationKind $kind): string
    {
        return $kind === VerificationKind::Company ? CompanyVerification::class : IdentityVerification::class;
    }

    public function emailVerified(int $userId): bool
    {
        return User::query()->whereKey($userId)->whereNotNull('email_verified_at')->exists();
    }

    public function isAdmin(int $userId): bool
    {
        return User::query()->whereKey($userId)->where('is_admin', true)->exists();
    }

    public function find(VerificationKind $kind, int $id, bool $excludeDrafts = false, bool $forUpdate = false): IdentityVerification|CompanyVerification|null
    {
        $query = $this->model($kind)::query();
        if ($excludeDrafts) {
            $query->where('status', '!=', 'draft');
        }
        if ($forUpdate) {
            $query->lockForUpdate();
        }

        return $query->find($id);
    }

    public function latest(int $userId, VerificationKind $kind): IdentityVerification|CompanyVerification|null
    {
        return $this->model($kind)::query()->where('user_id', $userId)->latest('id')->first();
    }

    public function active(int $userId, VerificationKind $kind, bool $forUpdate = false): IdentityVerification|CompanyVerification|null
    {
        return $this->model($kind)::query()->when($forUpdate, fn ($q) => $q->lockForUpdate())->where('user_id', $userId)
            ->whereIn('status', VerificationRules::OPEN_STATUSES)->latest('id')->first();
    }

    public function currentApprovalExpiry(int $userId, VerificationKind $kind): ?\DateTimeInterface
    {
        return $this->model($kind)::query()->where('user_id', $userId)
            ->where('status', 'approved')->where('expires_at', '>', now())
            ->latest('expires_at')->first()?->expires_at;
    }

    public function history(int $userId, VerificationKind $kind): array
    {
        return $this->model($kind)::query()->where('user_id', $userId)->latest('id')->get()
            ->map(fn ($r) => ['status' => (string) $r->status, 'current_approval' => $r->isApproved()])
            ->all();
    }

    public function createDraft(int $userId, VerificationKind $kind): IdentityVerification|CompanyVerification
    {
        $attributes = ['user_id' => $userId, 'status' => 'draft', 'last_step' => 1];
        if ($kind === VerificationKind::Company) {
            $attributes['company_name'] = '';
        }

        return $this->model($kind)::create($attributes);
    }

    public function update(IdentityVerification|CompanyVerification $row, array $attributes): void
    {
        $row->forceFill($attributes)->save();
    }

    public function deleteDraft(IdentityVerification|CompanyVerification $row): void
    {
        VerificationEvent::where('kind', $row::KIND)->where('verification_id', $row->id)->delete();
        $row->delete();
    }

    public function recordEvent(IdentityVerification|CompanyVerification $row, string $event, ?int $actorId = null, ?string $note = null, array $meta = []): void
    {
        VerificationEvent::create([
            'kind' => $row::KIND,
            'verification_id' => $row->id,
            'actor_id' => $actorId,
            'event' => $event,
            'note' => $note,
            'meta' => $meta ?: null,
        ]);
    }

    public function queue(?VerificationKind $type, string $status, string $search): Collection
    {
        $rows = collect();
        foreach (VerificationKind::cases() as $kind) {
            if ($type !== null && $type !== $kind) {
                continue;
            }
            $query = $this->model($kind)::query()->with('user');
            match ($status) {
                'pending' => $query->whereIn('status', VerificationRules::REVIEWABLE_STATUSES),
                'all' => $query->where('status', '!=', 'draft'),
                default => $query->where('status', $status),
            };
            if ($search !== '') {
                $like = CaseInsensitiveLike::contains($search);
                $op = CaseInsensitiveLike::operator();
                $query->where(function ($q) use ($like, $op, $kind): void {
                    $q->whereHas('user', fn ($u) => $u->where('name', $op, $like)->orWhere('email', $op, $like));
                    $kind === VerificationKind::Company
                        ? $q->orWhere('company_name', $op, $like)->orWhere('registration_number', $op, $like)
                        : $q->orWhere('full_name_on_document', $op, $like);
                });
            }
            foreach ($query->get() as $row) {
                $rows->push(['kind' => $kind->value, 'row' => $row, 'at' => $row->submitted_at ?? $row->created_at]);
            }
        }

        return $rows;
    }

    public function lapsedApprovals(VerificationKind $kind): iterable
    {
        return $this->model($kind)::query()->where('status', 'approved')->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())->get();
    }

    public function purgeable(VerificationKind $kind, \DateTimeInterface $cutoff): iterable
    {
        return $this->model($kind)::query()->whereIn('status', ['rejected', 'expired', 'withdrawn'])->whereNull('files_purged_at')
            ->where(fn ($q) => $q
                ->where(fn ($a) => $a->where('status', 'expired')->where('expires_at', '<=', $cutoff))
                ->orWhere(fn ($b) => $b->where('status', '!=', 'expired')->where(fn ($c) => $c
                    ->where('reviewed_at', '<=', $cutoff)
                    ->orWhere(fn ($d) => $d->whereNull('reviewed_at')->where('updated_at', '<=', $cutoff)))))
            ->get();
    }

    public function strippable(VerificationKind $kind, \DateTimeInterface $before): iterable
    {
        return $this->model($kind)::query()->where('status', 'approved')->whereNull('files_purged_at')
            ->where('reviewed_at', '<=', $before)->get();
    }
}

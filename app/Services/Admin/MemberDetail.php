<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Models\MembershipCertificate;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Infrastructure\Companies\Models\Company;
use Infrastructure\Persistence\Eloquent\Models\MembershipApplicationRecord;

/**
 * Read model behind the admin member detail page. A member is an approved
 * membership application; its account (users, by email), company (through
 * company_members) and every satellite record hang off it. The header and
 * status strip are loaded once; each tab's query runs only for that tab.
 */
final class MemberDetail
{
    public const TABS = ['overview', 'membership', 'company', 'representatives', 'documents', 'certificates', 'cards', 'payments', 'programmes', 'communications', 'activity', 'audit'];

    public readonly ?User $user;

    public readonly ?Company $company;

    public readonly ?MembershipCertificate $certificate;

    public readonly ?User $manager;

    private function __construct(public readonly MembershipApplicationRecord $application)
    {
        $this->user = User::query()->where('email', mb_strtolower((string) $application->email))->first();
        $companyId = $this->user === null ? null : DB::table('company_members')
            ->join('companies', 'companies.id', '=', 'company_members.company_id')
            ->where('company_members.user_id', $this->user->id)
            ->whereNull('companies.deleted_at')
            ->orderByRaw("case when company_members.role = 'owner' then 0 else 1 end")
            ->value('company_members.company_id');
        $this->company = $companyId === null ? null : Company::query()->find($companyId);
        $this->certificate = MembershipCertificate::query()->where('application_reference', $application->reference)->latest('id')->first();
        $this->manager = $application->account_manager_id === null ? null : User::query()->find($application->account_manager_id);
    }

    /** The approved application with this reference, or null (pending/declined ones are not members). */
    public static function find(string $reference): ?self
    {
        $application = MembershipApplicationRecord::query()->with('tier')->where('reference', $reference)->where('status', 'approved')->first();

        return $application === null ? null : new self($application);
    }

    public function reference(): string
    {
        return (string) $this->application->reference;
    }

    public function displayName(): string
    {
        return $this->company?->displayName() ?: ((string) $this->application->organisation ?: (string) $this->application->applicant_name);
    }

    public function standing(): string
    {
        return (string) ($this->application->standing ?? 'active');
    }

    public function tierName(): string
    {
        return (string) ($this->application->tier?->name ?? '');
    }

    public function tierSlug(): string
    {
        return (string) ($this->application->tier?->slug ?? '');
    }

    /** Membership start: the certificate issue date (set at approval), else the submission. */
    public function memberSince(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->certificate?->issued_at ?? $this->application->submitted_at);
    }

    public function expiresAt(): ?CarbonImmutable
    {
        return $this->certificate?->valid_through === null ? null : CarbonImmutable::parse($this->certificate->valid_through);
    }

    public function regionSlug(): ?string
    {
        return $this->company?->region;
    }

    public function regionName(): ?string
    {
        return $this->company?->regionName();
    }

    public function regionalOffice(): ?string
    {
        $slug = $this->regionSlug();

        return $slug === null ? null : (config('admin.regional_offices')[$slug] ?? null);
    }

    /** Validity as "N years, M months" style parts relative to now. */
    public static function span(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $diff = $from->diff($to);

        return ['years' => $diff->y, 'months' => $diff->m, 'days' => $diff->days];
    }

    /** @return array<string, bool|null> check => passed (null = not applicable) */
    public function health(): array
    {
        $userId = $this->user?->id;
        $docs = $this->company === null ? collect() : DB::table('company_documents')->where('company_id', $this->company->id)->pluck('status');
        $dues = $userId === null ? collect() : DB::table('dues_invoices')->where('user_id', $userId)->pluck('status');

        return [
            'documents' => $docs->isEmpty() ? false : ! $docs->contains('rejected') && $docs->contains('accepted'),
            'active' => $this->standing() === 'active' && $this->certificate?->status() === 'valid',
            'dues' => $dues->isEmpty() ? null : $dues->every(static fn ($s): bool => in_array($s, ['paid', 'waived'], true)),
            'company' => $this->company !== null && ($this->company->status === 'active' || (bool) $this->user?->isCompanyVerified()),
            'card' => $userId !== null && DB::table('print_requests')->where('user_id', $userId)->where('document', 'membership_card')
                ->whereIn('status', ['paid', 'printing', 'ready', 'collected', 'delivered'])->exists(),
            'certificate' => $this->certificate !== null && $this->certificate->status() === 'valid',
        ];
    }

    /** @return list<array{key: string, at: ?CarbonImmutable, icon: string}> chronological milestones from real timestamps */
    public function timeline(): array
    {
        $userId = $this->user?->id;
        $at = static fn ($v): ?CarbonImmutable => $v === null ? null : CarbonImmutable::parse($v);

        $steps = [
            ['key' => 'submitted', 'icon' => 'file-text', 'at' => $at($this->application->submitted_at)],
            ['key' => 'approved', 'icon' => 'check-circle', 'at' => $at($this->certificate?->created_at)],
            ['key' => 'registration_paid', 'icon' => 'credit-card', 'at' => $userId === null ? null : $at(DB::table('registration_invoices')->where('user_id', $userId)->where('status', 'paid')->min('paid_at'))],
            ['key' => 'card_issued', 'icon' => 'id-card', 'at' => $userId === null ? null : $at(DB::table('print_requests')->where('user_id', $userId)->where('document', 'membership_card')->whereNotNull('paid_at')->min('paid_at'))],
            ['key' => 'certificate_issued', 'icon' => 'award', 'at' => $at($this->certificate?->pdf_issued_at ?? $this->certificate?->issued_at)],
            ['key' => 'profile_updated', 'icon' => 'building-2', 'at' => $at($this->company?->updated_at)],
            ['key' => 'renewal_reminder', 'icon' => 'bell', 'at' => $userId === null ? null : $at(DB::table('dues_invoices')->where('user_id', $userId)->max('last_reminded_at'))],
        ];

        return $steps;
    }

    /** Outbox events on this member record, or performed by the member. */
    public function activity(int $limit = 50): Collection
    {
        $userId = $this->user?->id;

        return DB::table('outbox_events')
            ->where(function ($q) use ($userId): void {
                $q->where(fn ($q) => $q->where('aggregate_type', 'membership_application')->where('aggregate_id', $this->reference()));
                if ($userId !== null) {
                    $q->orWhere('actor_id', (string) $userId);
                }
            })
            ->orderByDesc('occurred_at')
            ->limit($limit)
            ->get(['id', 'type', 'actor_id', 'payload', 'occurred_at'])
            ->map(function (object $e): object {
                $e->payload = json_decode((string) $e->payload, true) ?: [];
                $e->occurred_at = CarbonImmutable::parse($e->occurred_at);

                return $e;
            });
    }

    /** @return array<int, string> user id => name, for the "performed by" column */
    public function actorNames(Collection $rows, string $column = 'actor_id'): array
    {
        $ids = $rows->pluck($column)->filter()->map(static fn ($v): int => (int) $v)->unique()->values();

        return $ids->isEmpty() ? [] : User::query()->whereIn('id', $ids)->pluck('name', 'id')->all();
    }

    public function documents(?int $limit = null): Collection
    {
        if ($this->company === null) {
            return collect();
        }

        return DB::table('company_documents')->where('company_id', $this->company->id)->orderByDesc('id')
            ->when($limit !== null, fn ($q) => $q->limit($limit))->get();
    }

    public function verifications(): array
    {
        $userId = $this->user?->id;

        return $userId === null ? ['identity' => collect(), 'company' => collect()] : [
            'identity' => DB::table('identity_verifications')->where('user_id', $userId)->orderByDesc('id')->get(['id', 'status', 'document_type', 'full_name_on_document', 'document_number_last4', 'document_expiry', 'submitted_at', 'reviewed_at']),
            'company' => DB::table('company_verifications')->where('user_id', $userId)->orderByDesc('id')->get(['id', 'status', 'company_name', 'registration_number', 'submitted_at', 'reviewed_at']),
        ];
    }

    public function people(): Collection
    {
        return $this->company === null ? collect() : $this->company->people()->get();
    }

    /** The latest approved identity verification of the account holder (the authorised representative). */
    public function representativeIdentity(): ?object
    {
        return $this->user === null ? null : DB::table('identity_verifications')->where('user_id', $this->user->id)
            ->where('status', 'approved')->orderByDesc('id')->first(['full_name_on_document', 'document_type', 'document_number_last4', 'document_expiry', 'expires_at']);
    }

    /** @return array<string, mixed> */
    public function membership(): array
    {
        $userId = $this->user?->id;

        return [
            'subscriptions' => $userId === null ? collect() : DB::table('plan_subscriptions as s')->leftJoin('membership_plans as p', 'p.id', '=', 's.plan_id')
                ->where('s.user_id', $userId)->orderByDesc('s.id')->get(['s.*', 'p.name as plan_name']),
            'dues' => $userId === null ? collect() : DB::table('dues_invoices')->where('user_id', $userId)->orderByDesc('year')->orderByDesc('id')->get(),
            'registration' => DB::table('registration_invoices')->where(fn ($q) => $q->where('application_reference', $this->reference())->when($userId !== null, fn ($q) => $q->orWhere('user_id', $userId)))->orderByDesc('id')->get(),
            'notes' => DB::table('member_notes as n')->leftJoin('users as u', 'u.id', '=', 'n.author_id')
                ->where('n.membership_application_id', $this->application->id)->orderByDesc('n.id')->get(['n.*', 'u.name as author_name']),
        ];
    }

    /** @return array<string, Collection> */
    public function certificates(): array
    {
        $userId = $this->user?->id;

        return [
            'membership' => MembershipCertificate::query()->where('application_reference', $this->reference())->orderByDesc('id')->get(),
            'petitions' => $userId === null ? collect() : DB::table('petition_certificates as c')
                ->join('petitions as p', 'p.id', '=', 'c.petition_id')
                ->leftJoin('petition_signatures as s', 's.id', '=', 'c.signature_id')
                ->where(fn ($q) => $q->where('s.user_id', $userId)->orWhere('p.created_by', $userId))
                ->orderByDesc('c.id')->get(['c.*', 'p.title as petition_title']),
        ];
    }

    public function printRequests(): Collection
    {
        return $this->user === null ? collect() : DB::table('print_requests')->where('user_id', $this->user->id)->orderByDesc('id')->get();
    }

    public function payments(): Collection
    {
        return $this->user === null ? collect() : DB::table('payment_intents')->where('payer_user_id', $this->user->id)
            ->orderByDesc('created_at')->limit(100)
            ->get(['id', 'purpose', 'amount_minor', 'currency', 'channel', 'provider', 'status', 'description', 'succeeded_at', 'created_at']);
    }

    public function programmes(): Collection
    {
        return $this->user === null ? collect() : DB::table('project_contributions as c')->join('projects as p', 'p.id', '=', 'c.project_id')
            ->where('c.member_id', $this->user->id)->orderByDesc('c.id')
            ->get(['c.id', 'c.amount_minor', 'c.currency', 'c.status', 'c.source', 'c.confirmed_at', 'c.created_at', 'p.title', 'p.slug']);
    }

    public function communications(): Collection
    {
        return $this->user === null ? collect() : DB::table('notifications')
            ->where('notifiable_type', $this->user->getMorphClass())->where('notifiable_id', $this->user->id)
            ->orderByDesc('created_at')->limit(100)->get()
            ->map(function (object $n): object {
                $n->data = json_decode((string) $n->data, true) ?: [];

                return $n;
            });
    }

    /** Commands the member ran (audit_logs carries the actor, not the subject). */
    public function auditLogs(int $limit = 100): Collection
    {
        return $this->user === null ? collect() : DB::table('audit_logs')->where('actor_id', (string) $this->user->id)
            ->orderByDesc('id')->limit($limit)->get();
    }

    /** @return array<string, mixed> key/value block of the overview "Audit information" card */
    public function auditInfo(): array
    {
        $last = DB::table('outbox_events')->where('aggregate_type', 'membership_application')->where('aggregate_id', $this->reference())
            ->orderByDesc('occurred_at')->first(['actor_id', 'occurred_at']);
        $version = DB::table('outbox_events')->where('aggregate_type', 'membership_application')->where('aggregate_id', $this->reference())->count();
        $lastIp = $this->user === null ? null : DB::table('audit_logs')->where('actor_id', (string) $this->user->id)->whereNotNull('ip')->orderByDesc('id')->value('ip');

        return [
            'created_by' => (string) $this->application->applicant_name,
            'created_at' => CarbonImmutable::parse($this->application->created_at ?? $this->application->submitted_at),
            'modified_by' => $last?->actor_id === null ? null : User::query()->whereKey((int) $last->actor_id)->value('name'),
            'modified_at' => CarbonImmutable::parse($last->occurred_at ?? $this->application->updated_at ?? $this->application->submitted_at),
            'ip' => $lastIp,
            'version' => $version + 1,
            'environment' => app()->environment(),
        ];
    }

    /** @return Collection<int, User> staff who can be account managers */
    public static function staff(): Collection
    {
        return User::query()->where('is_admin', true)->orderBy('name')->get(['id', 'name', 'email']);
    }
}

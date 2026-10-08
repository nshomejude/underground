<?php

declare(strict_types=1);

namespace App\Services\Portal;

use App\Models\MembershipCertificate;
use App\Models\Message;
use App\Models\User;
use Application\Membership\Queries\FindMembershipApplicationByEmail;
use Application\Membership\Queries\ListMembershipTiers;
use Application\Messaging\Support\OpenConversationIds;
use Domain\Membership\Entities\MembershipApplication;
use Domain\Membership\ValueObjects\MembershipApplicationStatus;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Infrastructure\Companies\Models\Company;
use Infrastructure\Petitions\Models\PetitionCertificateModel;
use Throwable;

/**
 * Read-only facts the member portal shell and dashboard show: the member's
 * company, membership standing, issued certificates and unread messages.
 * Every lookup degrades to null/empty so a missing table or feature never
 * breaks a page. Memoised per user for the request.
 */
final class PortalContext
{
    /** @var array<int, array<string, mixed>> */
    private array $memo = [];

    public function __construct(
        private readonly FindMembershipApplicationByEmail $findApplication,
        private readonly ListMembershipTiers $tiers,
    ) {}

    /** @return array<string, mixed> */
    public function for(?User $user): array
    {
        if ($user === null) {
            return $this->empty();
        }

        return $this->memo[$user->id] ??= $this->build($user);
    }

    /** @return array<string, mixed> */
    private function empty(): array
    {
        return ['application' => null, 'approved' => false, 'company' => null, 'tierName' => null, 'memberId' => null,
            'issuedOn' => null, 'validThrough' => null, 'certificate' => null, 'unread' => 0, 'certifications' => []];
    }

    /** @return array<string, mixed> */
    private function build(User $user): array
    {
        $out = $this->empty();

        $application = $this->safe(fn (): ?MembershipApplication => ($this->findApplication)($user->email));
        $out['application'] = $application;
        $out['approved'] = $application?->status() === MembershipApplicationStatus::Approved;
        $out['tierName'] = $application === null ? null : $this->safe(fn () => $this->tiers->bySlug($application->tier->value)?->name);
        $out['memberId'] = $application?->memberId() === null ? null : (string) $application->memberId();

        if ($out['approved']) {
            $out['issuedOn'] = Carbon::instance($application->submittedAt);
            $out['validThrough'] = Carbon::instance($application->submittedAt->modify('+1 year'));
        }

        if ($out['memberId'] !== null && Schema::hasTable('membership_certificates')) {
            $out['certificate'] = $this->safe(fn () => MembershipCertificate::query()->where('member_id', $out['memberId'])->latest('issued_at')->first());
            if ($out['certificate'] !== null) {
                $out['issuedOn'] = $out['certificate']->issued_at;
                $out['validThrough'] = $out['certificate']->valid_through;
            }
        }

        $out['company'] = $this->safe(fn () => Schema::hasTable('company_members')
            ? Company::query()->whereIn('id', fn ($q) => $q->select('company_id')->from('company_members')->where('user_id', $user->id))->orderBy('id')->first()
            : null);

        $out['unread'] = (int) ($this->safe(fn () => Schema::hasTable('messages')
            ? Message::query()->whereIn('conversation_id', OpenConversationIds::forUser($user->id))->whereNull('read_at')->where('sender_id', '!=', $user->id)->count()
            : 0) ?? 0);

        $out['certifications'] = $this->certifications($user, $out['certificate']);

        return $out;
    }

    /** @return list<array{title: string, ref: ?string, date: ?Carbon, status: string, href: ?string}> */
    private function certifications(User $user, ?MembershipCertificate $membership): array
    {
        $list = [];
        if ($membership !== null) {
            $list[] = ['title' => __('portal.cert.membership'), 'ref' => $membership->serial, 'date' => $membership->issued_at,
                'status' => $membership->status(), 'href' => route('account.certificate')];
        }

        $petitions = $this->safe(fn () => Schema::hasTable('petition_certificates')
            ? PetitionCertificateModel::query()->with('petition')->where('kind', PetitionCertificateModel::SIGNATORY)
                ->whereIn('signature_id', fn ($q) => $q->select('id')->from('petition_signatures')->where('user_id', $user->id))
                ->latest('issued_at')->limit(5)->get()
            : collect()) ?? collect();

        foreach ($petitions as $cert) {
            $list[] = ['title' => __('portal.cert.participation'), 'ref' => $cert->serial, 'subtitle' => $cert->petition?->title,
                'date' => $cert->issued_at, 'status' => $cert->revoked_at === null ? 'valid' : 'revoked',
                'href' => $cert->petition !== null ? route('petitions.participation', $cert->petition->slug) : null];
        }

        return $list;
    }

    private function safe(callable $fn): mixed
    {
        try {
            return $fn();
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\MembershipNotifier;
use Application\Membership\Actions\ApproveMembershipApplication;
use Application\Membership\Actions\AssignMembershipTier;
use Application\Membership\Actions\DeclineMembershipApplication;
use Application\Membership\Queries\ListMembershipApplications;
use Application\Membership\Queries\ListMembershipTiers;
use Domain\Membership\Entities\MembershipApplication;
use Domain\Membership\Repositories\MembershipApplicationRepository;
use Domain\Membership\ValueObjects\MembershipApplicationStatus;
use Domain\Membership\ValueObjects\MembershipReference;
use Domain\Shared\Exceptions\DomainException;
use Domain\Shared\ValueObjects\Slug;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The staff-facing review queue for membership applications: approve or
 * decline whatever is waiting. Every application starts life as Submitted
 * and must pass through UnderReview before it can be Approved or Declined
 * (see MembershipApplicationStatus::allowedTransitions()) — a first click
 * here quietly advances a Submitted application into UnderReview before
 * applying the requested decision, so staff never has to think about that
 * intermediate state.
 */
final class ApplicationReviewController extends Controller
{
    public function __construct(
        private readonly ListMembershipApplications $list,
        private readonly MembershipApplicationRepository $applications,
        private readonly ApproveMembershipApplication $approve,
        private readonly DeclineMembershipApplication $decline,
        private readonly AssignMembershipTier $assignTier,
        private readonly ListMembershipTiers $tiers,
    ) {}

    public function index(): View
    {
        return view('admin.applications.index', [
            'applications' => ($this->list)(),
        ]);
    }

    public function show(string $reference): View
    {
        return view('admin.applications.show', [
            'application' => $this->findOrFail($reference),
            // Staff may assign any tier, including admin-only ones (Honorary/Special).
            'tiers' => ($this->tiers)(),
        ]);
    }

    /** Approve, optionally under another tier chosen by staff (`tier`). */
    public function approve(string $reference, Request $request): RedirectResponse
    {
        $application = $this->findOrFail($reference);
        $tier = $request->validate(['tier' => ['nullable', 'string', 'exists:membership_tiers,slug']])['tier'] ?? null;

        try {
            if ($tier !== null) {
                $application = ($this->assignTier)($application, Slug::fromString($tier));
            }
            $this->advanceToUnderReview($application);
            ($this->approve)($application);
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        app(MembershipNotifier::class)->notify($application, 'approved');

        return back()->with('status', sprintf(
            'Application %s approved — member id %s issued.',
            $application->reference->value,
            $application->memberId(),
        ));
    }

    public function decline(string $reference): RedirectResponse
    {
        $application = $this->findOrFail($reference);

        try {
            $this->advanceToUnderReview($application);
            ($this->decline)($application);
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        app(MembershipNotifier::class)->notify($application, 'declined');

        return back()->with('status', sprintf('Application %s declined.', $application->reference->value));
    }

    /** Change the tier of an application or an existing member (any tier, including Honorary/Special). */
    public function assignTier(string $reference, Request $request): RedirectResponse
    {
        $application = $this->findOrFail($reference);
        $tier = $request->validate(['tier' => ['required', 'string', 'exists:membership_tiers,slug']])['tier'];

        try {
            $application = ($this->assignTier)($application, Slug::fromString($tier));
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('status', sprintf('Application %s is now in the %s tier.', $application->reference->value, $this->tiers->bySlug($tier)?->name ?? $tier));
    }

    private function findOrFail(string $reference): MembershipApplication
    {
        $application = $this->applications->findByReference(MembershipReference::fromString($reference));

        abort_if($application === null, 404);

        return $application;
    }

    private function advanceToUnderReview(MembershipApplication $application): void
    {
        if ($application->status() === MembershipApplicationStatus::Submitted) {
            $application->transitionTo(MembershipApplicationStatus::UnderReview);
        }
    }
}

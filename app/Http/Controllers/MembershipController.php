<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\StoreMembershipApplicationRequest;
use App\Services\MembershipNotifier;
use Application\Fees\Support\FeeSchedule;
use Application\Membership\Actions\ApplyForMembership;
use Application\Membership\DataTransferObjects\MembershipApplicationPayload;
use Application\Membership\Queries\ListMembershipTiers;
use Application\Plans\PlanCatalog;
use Domain\Membership\Entities\MembershipTier;
use Domain\Shared\Exceptions\DomainException;
use Domain\Shared\ValueObjects\EmailAddress;
use Domain\Shared\ValueObjects\Slug;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The Membership context's public contract: browse the membership categories
 * open to applications and submit an application for one. There is no public checkout — every
 * application is reviewed before a tier is granted.
 */
final class MembershipController extends Controller
{
    public function __construct(
        private readonly ListMembershipTiers $tiers,
        private readonly ApplyForMembership $apply,
        private readonly FeeSchedule $fees,
    ) {}

    public function index(): View
    {
        return view('membership.index', [
            'tiers' => $this->tiers->selfApplicable(),
            'fees' => $this->feesByTier(),
        ]);
    }

    /**
     * A visual preview of the physical membership card issued once an
     * application clears review — one illustrative sample per tier open to
     * applications. A real card is populated from an approved
     * MembershipApplication with this same component.
     */
    public function cards(PlanCatalog $catalog): View
    {
        $samples = array_values(array_filter(array_map(
            static fn (MembershipTier $tier): ?array => $catalog->sampleCard($tier->slug->value),
            $this->tiers->selfApplicable(),
        )));

        return view('membership.cards', ['samples' => $samples]);
    }

    public function create(string $tier): View
    {
        return view('membership.apply', [
            'tier' => $this->applicableTier($tier),
            'fees' => $this->feesByTier()[$tier] ?? $this->defaultFees(),
        ]);
    }

    public function store(string $tier, StoreMembershipApplicationRequest $request): RedirectResponse
    {
        $this->applicableTier($tier);

        $validated = $request->validated();

        $payload = new MembershipApplicationPayload(
            tier: Slug::fromString($tier),
            name: $validated['applicant_name'],
            organisation: $validated['organisation'] ?? null,
            email: EmailAddress::fromString($validated['email']),
            phone: $validated['phone'] ?? null,
            country: $validated['country'] ?? null,
            statement: $validated['statement'],
        );

        try {
            $application = ($this->apply)($payload);
        } catch (DomainException $exception) {
            return redirect()
                ->route('membership.apply', ['tier' => $tier])
                ->withInput()
                ->withErrors(['statement' => $exception->getMessage()]);
        }

        app(MembershipNotifier::class)->notify($application, 'received');

        return redirect()
            ->route('membership.apply', ['tier' => $tier])
            ->with('reference', $application->reference->value);
    }

    /** Unknown tiers and admin-assigned ones (Honorary/Special) are not public: 404. */
    private function applicableTier(string $slug): MembershipTier
    {
        return $this->tiers->applicableBySlug($slug)
            ?? throw new NotFoundHttpException(sprintf('"%s" is not a membership tier open to applications.', $slug));
    }

    /**
     * Registration and annual membership fee per tier slug from the fee catalogue
     * (tier_fees + this year's dues schedule). A tier not configured yet falls back
     * to the catalogue defaults in config/fees.php, so the public page never shows 0.
     *
     * @return array<string, array{registration: int, annual: int}>
     */
    private function feesByTier(): array
    {
        $out = [];
        foreach ($this->fees->tiers() as $row) {
            $default = $this->defaultFees();
            $out[$row['tier']] = [
                'registration' => $row['registration_fee_minor'] > 0 ? $row['registration_fee_minor'] : $default['registration'],
                'annual' => $row['membership_fee_minor'] > 0 ? $row['membership_fee_minor'] : $default['annual'],
            ];
        }

        return $out;
    }

    /** @return array{registration: int, annual: int} */
    private function defaultFees(): array
    {
        return [
            'registration' => (int) config('fees.defaults.registration_fee_minor', 0),
            'annual' => (int) config('fees.defaults.membership_fee_minor', 0),
        ];
    }
}

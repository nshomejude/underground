<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\Format;
use Application\Fees\Support\FeeSchedule;
use Application\Membership\Queries\ListMembershipTiers;
use Domain\Companies\ValueObjects\CompanyStatus;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;
use Infrastructure\Companies\Models\Company;
use Throwable;

/**
 * The public "Adhésion" section (overview and member benefits). Membership categories are the
 * real self-apply tiers with fees from the fee catalogue; the members figure is the live count of
 * active companies, falling back to the editorial figure in config('fecapme.stats').
 * The application flow itself stays on /membership.
 */
final class AdhesionController extends Controller
{
    public function __construct(
        private readonly ListMembershipTiers $tiers,
        private readonly FeeSchedule $fees,
    ) {}

    public function index(): View
    {
        return view('adhesion.index', [
            'tiers' => $this->tiers->selfApplicable(),
            'fees' => $this->feesByTier(),
            'members' => $this->membersFigure(),
            'nav' => $this->nav('overview'),
        ]);
    }

    public function benefits(): View
    {
        return view('adhesion.benefits', [
            'members' => $this->membersFigure(),
            'partnerBenefits' => Route::has('benefits.index') ? route('benefits.index') : null,
            'nav' => $this->nav('benefits'),
        ]);
    }

    /**
     * Sidebar sub-navigation. Links to unregistered routes are dropped.
     *
     * @return list<array{key: string, icon: string, href: string, active: bool}>
     */
    private function nav(string $active): array
    {
        $items = [
            ['overview', 'home', 'adhesion.index', null],
            ['categories', 'layers', 'adhesion.index', '#categories'],
            ['benefits', 'star', 'adhesion.benefits', null],
            ['how', 'clipboard-list', 'adhesion.index', '#processus'],
            ['track', 'scan-line', 'membership.track', null],
            ['verify', 'shield-check', 'verify.index', null],
            ['directory', 'building-2', 'companies.index', null],
            ['programmes', 'briefcase', 'capabilities.index', null],
            ['digital', 'monitor', 'services.digital', null],
            ['documents', 'file-text', 'pages.documents', null],
            ['faq', 'circle-help', 'pages.faq', null],
        ];

        $out = [];
        foreach ($items as [$key, $icon, $route, $anchor]) {
            if (! Route::has($route)) {
                continue;
            }
            $out[] = ['key' => $key, 'icon' => $icon, 'href' => route($route).($anchor ?? ''), 'active' => $key === $active];
        }

        return $out;
    }

    /** Live count of active member companies; the config figure when there are none (or no table). */
    private function membersFigure(): string
    {
        try {
            $count = Company::query()->where('status', CompanyStatus::Active->value)->count();
        } catch (Throwable) {
            $count = 0;
        }

        if ($count > 0) {
            return Format::number($count);
        }

        foreach ((array) config('fecapme.stats', []) as $stat) {
            if (($stat['key'] ?? null) === 'members') {
                return (string) $stat['value'];
            }
        }

        return '';
    }

    /** @return array<string, array{registration: int, annual: int}> */
    private function feesByTier(): array
    {
        $default = [
            'registration' => (int) config('fees.defaults.registration_fee_minor', 0),
            'annual' => (int) config('fees.defaults.membership_fee_minor', 0),
        ];

        $out = [];
        foreach ($this->fees->tiers() as $row) {
            $out[$row['tier']] = [
                'registration' => $row['registration_fee_minor'] > 0 ? $row['registration_fee_minor'] : $default['registration'],
                'annual' => $row['membership_fee_minor'] > 0 ? $row['membership_fee_minor'] : $default['annual'],
            ];
        }

        return $out + ['*' => $default];
    }
}

<?php

declare(strict_types=1);

namespace Interfaces\Http\Web\Benefits;

use Application\Benefits\Commands\RedeemVoucher;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Shared\Bus\CommandBus;

/** The partner's counter: redeem a member's voucher code (only codes for this partner's benefits are known). */
final class PartnerRedeemController
{
    public function __construct(private readonly CommandBus $commands) {}

    public function create(): View
    {
        return view('benefits.partner-redeem');
    }

    public function store(Request $request): RedirectResponse
    {
        $v = $request->validate(['code' => ['required', 'string', 'max:32'], 'note' => ['nullable', 'string', 'max:300']]);

        try {
            $this->commands->dispatch(new RedeemVoucher($v['code'], (int) $request->user()->id, $v['note'] ?? null));
        } catch (RuleViolation $violation) {
            return back()->withInput()->withErrors(['code' => $violation->getMessage()]);
        }

        return redirect()->route('partner.vouchers.redeem')->with('status', 'Voucher '.strtoupper($v['code']).' redeemed.');
    }
}

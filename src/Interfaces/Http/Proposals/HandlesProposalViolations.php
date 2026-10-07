<?php

declare(strict_types=1);

namespace Interfaces\Http\Proposals;

use Closure;
use Domain\Governance\Proposals\ProposalRuleViolation;
use Illuminate\Http\RedirectResponse;

/** Web pages: a 404 rule stays a 404 page; any other broken rule goes back to the form with its message. */
trait HandlesProposalViolations
{
    /** @param Closure(): RedirectResponse $action */
    private function attempt(Closure $action, string $field = 'proposal'): RedirectResponse
    {
        try {
            return $action();
        } catch (ProposalRuleViolation $e) {
            abort_if($e->status() === 404, 404);

            return back()->withInput()->withErrors([$field => $e->getMessage()]);
        }
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $read
     * @return T
     */
    private function visible(Closure $read): mixed
    {
        try {
            return $read();
        } catch (ProposalRuleViolation $e) {
            abort($e->status() === 404 ? 404 : 403);
        }
    }
}

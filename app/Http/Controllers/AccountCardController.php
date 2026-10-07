<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\CertificateService;
use Application\Membership\Queries\FindMembershipApplicationByEmail;
use Domain\Membership\ValueObjects\MembershipApplicationStatus;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Infrastructure\Fees\MembershipCardIssuer;

/**
 * "Ma carte de membre": the member's own card (front/back flip, full screen)
 * and its CR80 print PDF. Looked up only from the signed-in user's email, and
 * only for an approved application.
 */
final class AccountCardController extends Controller
{
    public function __construct(private readonly FindMembershipApplicationByEmail $findApplication) {}

    public function show(Request $request, AccountController $account): View
    {
        $application = ($this->findApplication)($request->user()->email);

        abort_if($application === null || $application->status() !== MembershipApplicationStatus::Approved, 404);

        $certificate = app(CertificateService::class)->ensureFor($application);

        return view('account.card', [
            ...$account->cardData($application),
            'verifyUrl' => $certificate?->verificationUrl(),
            'serial' => $certificate?->serial,
        ]);
    }

    public function pdf(Request $request, MembershipCardIssuer $cards): Response
    {
        try {
            $pdf = $cards->render((int) $request->user()->id);
        } catch (RuleViolation) {
            abort(404);
        }

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="carte-membre-fecapme.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}

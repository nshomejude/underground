<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\BridgesVerification;
use Application\Verification\Queries\GetVerificationHub;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/** The verification hub: where the member sees both verifications and their next action. */
final class VerificationController extends Controller
{
    use BridgesVerification;

    public function index(Request $request): View
    {
        $user = $request->user();

        return view('verification.index', ['user' => $user] + $this->query(new GetVerificationHub($user->id)));
    }
}

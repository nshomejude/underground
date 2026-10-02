<?php

declare(strict_types=1);

namespace Interfaces\Http\Api\V1\Controllers;

use App\Http\Controllers\Controller;
use Application\Verification\Queries\GetVerificationStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Shared\Bus\QueryBus;

/** GET /api/v1/verification/status: the key owner's verification status. Read-only; no documents via the API. */
final class VerificationStatusController extends Controller
{
    public function __construct(private readonly QueryBus $queries) {}

    public function show(Request $request): JsonResponse
    {
        $view = $this->queries->ask(new GetVerificationStatus((int) $request->user()->getAuthIdentifier()));

        return response()->json(['data' => $view->toApi()]);
    }
}

<?php

declare(strict_types=1);

namespace Interfaces\Http\Api\V1\Controllers;

use Application\Network\Commands\EnsureProfile;
use Application\Network\Commands\UpdateProfile;
use Application\Network\Queries\GetOwnProfile;
use Application\Network\Support\ProfilePresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Interfaces\Http\Api\V1\Network\Resources;
use Interfaces\Http\Api\V1\Requests\UpdateMemberProfileRequest;
use Shared\Bus\CommandBus;
use Shared\Bus\QueryBus;

/** The key owner's own profile. */
final class MemberProfileController extends Controller
{
    public function __construct(
        private readonly CommandBus $commands,
        private readonly QueryBus $queries,
        private readonly ProfilePresenter $presenter,
    ) {}

    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->payload($request->user()->id)]);
    }

    public function update(UpdateMemberProfileRequest $request): JsonResponse
    {
        $this->commands->dispatch(new UpdateProfile($request->user()->id, $request->changes()));

        return response()->json(['data' => $this->payload($request->user()->id)]);
    }

    /** @return array<string, mixed> */
    private function payload(int $userId): array
    {
        $this->commands->dispatch(new EnsureProfile($userId));
        $view = $this->queries->ask(new GetOwnProfile($userId));

        return Resources::member($this->presenter->publicPayload($view->profile)) + [
            'visibility' => $view->profile->visibility,
            'checklist' => $view->checklist,
        ];
    }
}

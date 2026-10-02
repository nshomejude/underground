<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use Application\Network\Commands\EnsureProfile;
use Application\Network\Commands\UpdateProfile;
use Application\Network\Queries\GetOwnProfile;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Shared\Bus\CommandBus;
use Shared\Bus\QueryBus;

/** The signed-in member's own profile editor. Always scoped to the current user. */
final class ProfileController extends Controller
{
    public function __construct(
        private readonly CommandBus $commands,
        private readonly QueryBus $queries,
    ) {}

    public function show(Request $request): View
    {
        $this->commands->dispatch(new EnsureProfile($request->user()->id));
        $view = $this->queries->ask(new GetOwnProfile($request->user()->id));

        return view('account.profile.edit', [
            'profile' => $view->profile,
            'checklist' => $view->checklist,
            'score' => $view->score,
            'canUseNetwork' => $view->canUseNetwork,
            'isMember' => $view->isMember,
            'identityVerified' => $view->identityVerified,
        ]);
    }

    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $score = $this->commands->dispatch(new UpdateProfile($request->user()->id, $request->sectionData()));
        $section = (string) $request->input('section');

        return redirect(route('account.profile').'#'.$section)
            ->with('status', 'Saved. Your profile is now '.$score.'% complete.');
    }
}

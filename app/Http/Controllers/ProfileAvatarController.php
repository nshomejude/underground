<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\ProfileAvatarRequest;
use Application\Network\Commands\ChangeAvatar;
use Application\Network\Commands\RemoveAvatar;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Shared\Bus\CommandBus;

final class ProfileAvatarController extends Controller
{
    public function __construct(private readonly CommandBus $commands) {}

    public function store(ProfileAvatarRequest $request): RedirectResponse
    {
        $file = $request->file('avatar');
        $this->commands->dispatch(new ChangeAvatar($request->user()->id, (string) $file->getRealPath(), (string) $file->extension()));

        return redirect(route('account.profile').'#identity')->with('status', 'Your photo has been updated.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $this->commands->dispatch(new RemoveAvatar($request->user()->id));

        return redirect(route('account.profile').'#identity')->with('status', 'Your photo has been removed.');
    }
}

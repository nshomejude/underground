<?php

namespace App\Http\Controllers\Dev;

use App\Http\Controllers\Auth\TwoFactorChallengeController;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * DEV ONLY. Registered only when APP_ENV=local and PARITY_LOGIN=true, and
 * refuses any client that is not 127.0.0.1. Lets the parity harness take
 * logged-in screenshots without passwords or TOTP codes.
 */
class ParityLoginController extends Controller
{
    /** Whether routes/web.php registers the route at all. */
    public static function shouldRegister(): bool
    {
        return app()->environment('local') && (bool) config('parity.enabled');
    }

    public static function allowed(Request $request): bool
    {
        return self::shouldRegister() && $request->ip() === '127.0.0.1';
    }

    public function __invoke(Request $request, string $email): RedirectResponse
    {
        abort_unless(self::allowed($request), 404);

        $user = User::query()->where('email', $email)->first();
        abort_if($user === null, 404);

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->forget(TwoFactorChallengeController::SESSION_KEY);
        $request->session()->put('two_factor.passed', true);

        $to = (string) $request->query('to', '/');

        return redirect()->to(str_starts_with($to, '/') && ! str_starts_with($to, '//') ? $to : '/');
    }
}

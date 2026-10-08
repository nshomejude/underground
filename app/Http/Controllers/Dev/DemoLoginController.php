<?php

namespace App\Http\Controllers\Dev;

use App\Http\Controllers\Auth\TwoFactorChallengeController;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

/**
 * DEV ONLY one-click login as a seeded demo account (see config/demo.php).
 * Registered only when APP_ENV=local and DEMO_LOGIN=true; answers loopback
 * clients only; signs in only as an email listed in config('demo.accounts').
 */
class DemoLoginController extends Controller
{
    public static function shouldRegister(): bool
    {
        return app()->environment('local') && (bool) config('demo.enabled');
    }

    public static function allowed(Request $request): bool
    {
        return self::shouldRegister() && in_array($request->ip(), ['127.0.0.1', '::1'], true);
    }

    /** @return array<string, array{0: string, 1: string, 2: string, 3: string}> accounts that exist in the database */
    public static function accounts(): array
    {
        $configured = (array) config('demo.accounts', []);
        $existing = User::query()->whereIn('email', array_keys($configured))->pluck('email')->all();

        return array_intersect_key($configured, array_flip($existing));
    }

    public function __invoke(Request $request): RedirectResponse
    {
        abort_unless(self::allowed($request), 404);

        $email = (string) $request->input('email');
        // Emails contain dots, so read the whole map rather than a dotted config key.
        $account = ((array) config('demo.accounts', []))[$email] ?? null;
        abort_if($account === null, 404);

        $user = User::query()->where('email', $email)->first();
        abort_if($user === null, 404);

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->forget(TwoFactorChallengeController::SESSION_KEY);
        $request->session()->put('two_factor.passed', true);

        $landing = $account[2] ?? 'account.show';

        return redirect()->route(Route::has($landing) ? $landing : 'account.show');
    }
}

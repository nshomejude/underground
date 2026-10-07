<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves the UI language (French default, English alternative).
 * Priority: ?lang= (persisted to session + cookie + user) > session > user
 * preference > cookie > Accept-Language > config('app.locale').
 */
class SetLocale
{
    public const SESSION_KEY = 'locale';

    public const COOKIE = 'fecapme_locale';

    public function handle(Request $request, Closure $next): Response
    {
        $explicit = self::normalise($request->query('lang'));
        $locale = $explicit ?? $this->resolve($request);

        if ($explicit !== null) {
            self::remember($request, $explicit);
        }

        app()->setLocale($locale);
        Carbon::setLocale($locale);

        return $next($request);
    }

    /** @return list<string> */
    public static function supported(): array
    {
        return array_values((array) config('app.supported_locales', ['fr', 'en']));
    }

    public static function normalise(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $value = strtolower(substr(trim($value), 0, 2));

        return in_array($value, self::supported(), true) ? $value : null;
    }

    /** Persist an explicit choice to the session, a 1-year cookie and the user's profile. */
    public static function remember(Request $request, string $locale): void
    {
        if ($request->hasSession()) {
            $request->session()->put(self::SESSION_KEY, $locale);
        }
        Cookie::queue(self::COOKIE, $locale, 60 * 24 * 365);

        $user = $request->user();
        if ($user !== null && $user->getAttribute('locale') !== $locale) {
            try {
                $user->forceFill(['locale' => $locale])->saveQuietly();
            } catch (QueryException) {
                // Column not migrated yet: session + cookie still carry the choice.
            }
        }
    }

    private function resolve(Request $request): string
    {
        $candidates = [
            $request->hasSession() ? $request->session()->get(self::SESSION_KEY) : null,
            $request->user()?->getAttribute('locale'),
            $request->cookie(self::COOKIE),
            $request->headers->has('Accept-Language') ? $this->fromAcceptLanguage($request) : null,
        ];

        foreach ($candidates as $candidate) {
            if (($locale = self::normalise($candidate)) !== null) {
                return $locale;
            }
        }

        return self::normalise(config('app.locale')) ?? 'fr';
    }

    private function fromAcceptLanguage(Request $request): ?string
    {
        foreach ($request->getLanguages() as $language) {
            if (($locale = self::normalise($language)) !== null) {
                return $locale;
            }
        }

        return null;
    }
}

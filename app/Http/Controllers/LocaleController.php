<?php

namespace App\Http\Controllers;

use App\Http\Middleware\SetLocale;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class LocaleController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'locale' => ['required', 'string', 'in:'.implode(',', SetLocale::supported())],
        ]);

        SetLocale::remember($request, $validated['locale']);
        app()->setLocale($validated['locale']);

        $back = (string) $request->input('redirect', '');
        // Only same-site relative paths, never an open redirect.
        if ($back !== '' && str_starts_with($back, '/') && ! str_starts_with($back, '//') && ! str_contains($back, '\\')) {
            return redirect()->to($back);
        }

        return redirect()->back(fallback: '/');
    }
}

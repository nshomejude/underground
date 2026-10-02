<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\BridgesApiProduct;
use Application\ApiProduct\Commands\CreateApiKey;
use Application\ApiProduct\Commands\RevokeApiKey;
use Application\ApiProduct\Commands\RotateApiKey;
use Application\ApiProduct\Queries\ListApiKeys;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Member API key management. A key's secret is shown once (flashed), only its hash is stored. */
final class ApiKeyController extends Controller
{
    use BridgesApiProduct;

    public function index(Request $request): View
    {
        return view('account.api.index', $this->query(new ListApiKeys($request->user()->id)) + ['issued' => session('issued')]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'scopes' => ['required', 'array', 'min:1'],
            'scopes.*' => ['string', 'max:64'],
            'expires_in_days' => ['nullable', 'integer', 'in:30,90,180,365'],
        ]);

        $secret = $this->command(new CreateApiKey(
            $request->user()->id,
            $data['name'],
            array_values($data['scopes']),
            isset($data['expires_in_days']) ? now()->addDays((int) $data['expires_in_days']) : null,
        ));

        return redirect()->route('account.api')->with('issued', ['title' => 'Key "'.$data['name'].'" created', 'secret' => $secret->plainText, 'kind' => 'key']);
    }

    public function rotate(Request $request, int $key): RedirectResponse
    {
        $secret = $this->command(new RotateApiKey($request->user()->id, $key));

        return redirect()->route('account.api')->with('issued', ['title' => 'Key rotated. The old secret no longer works', 'secret' => $secret->plainText, 'kind' => 'key']);
    }

    public function revoke(Request $request, int $key): RedirectResponse
    {
        $this->command(new RevokeApiKey($request->user()->id, $key));

        return redirect()->route('account.api')->with('status', 'Key revoked.');
    }
}

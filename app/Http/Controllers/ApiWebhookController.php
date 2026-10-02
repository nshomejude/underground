<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\BridgesApiProduct;
use Application\ApiProduct\Commands\DeleteWebhookEndpoint;
use Application\ApiProduct\Commands\RegisterWebhookEndpoint;
use Application\ApiProduct\Commands\ReplayWebhookDelivery;
use Application\ApiProduct\Commands\RotateWebhookSecret;
use Application\ApiProduct\Commands\UpdateWebhookEndpoint;
use Application\ApiProduct\Queries\GetWebhookEndpoint;
use Application\ApiProduct\Queries\ListWebhookEndpoints;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Member webhook endpoints, delivery log and manual replay. */
final class ApiWebhookController extends Controller
{
    use BridgesApiProduct;

    public function index(Request $request): View
    {
        return view('account.api.webhooks', $this->query(new ListWebhookEndpoints($request->user()->id)) + ['issued' => session('issued')]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'url' => ['required', 'string', 'max:2048'],
            'events' => ['required', 'array', 'min:1'],
            'events.*' => ['string', 'max:120'],
            'description' => ['nullable', 'string', 'max:120'],
        ]);

        $secret = $this->command(new RegisterWebhookEndpoint($request->user()->id, $data['url'], array_values($data['events']), $data['description'] ?? null));

        return redirect()->route('account.api.webhooks.show', $secret->id)
            ->with('issued', ['title' => 'Endpoint added. Keep its signing secret safe', 'secret' => $secret->plainText, 'kind' => 'secret']);
    }

    public function show(Request $request, int $endpoint): View
    {
        return view('account.api.webhook', $this->query(new GetWebhookEndpoint($request->user()->id, $endpoint)) + ['issued' => session('issued')]);
    }

    public function update(Request $request, int $endpoint): RedirectResponse
    {
        $data = $request->validate([
            'url' => ['sometimes', 'string', 'max:2048'],
            'events' => ['sometimes', 'array', 'min:1'],
            'events.*' => ['string', 'max:120'],
            'description' => ['nullable', 'string', 'max:120'],
            'active' => ['sometimes', 'boolean'],
        ]);

        $this->command(new UpdateWebhookEndpoint(
            $request->user()->id, $endpoint, $data['url'] ?? null,
            isset($data['events']) ? array_values($data['events']) : null,
            array_key_exists('active', $data) ? (bool) $data['active'] : null,
            $data['description'] ?? null,
        ));

        return redirect()->route('account.api.webhooks.show', $endpoint)->with('status', 'Endpoint updated.');
    }

    public function destroy(Request $request, int $endpoint): RedirectResponse
    {
        $this->command(new DeleteWebhookEndpoint($request->user()->id, $endpoint));

        return redirect()->route('account.api.webhooks')->with('status', 'Endpoint removed.');
    }

    public function rotateSecret(Request $request, int $endpoint): RedirectResponse
    {
        $secret = $this->command(new RotateWebhookSecret($request->user()->id, $endpoint));

        return redirect()->route('account.api.webhooks.show', $endpoint)
            ->with('issued', ['title' => 'Signing secret rotated', 'secret' => $secret->plainText, 'kind' => 'secret']);
    }

    public function replay(Request $request, int $endpoint, int $delivery): RedirectResponse
    {
        $this->command(new ReplayWebhookDelivery($request->user()->id, $delivery));

        return redirect()->route('account.api.webhooks.show', $endpoint)->with('status', 'Delivery queued again.');
    }
}

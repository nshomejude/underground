<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\NetworkConnectRequest;
use App\Models\Connection;
use Application\Network\Commands\BlockMember;
use Application\Network\Commands\RemoveConnection;
use Application\Network\Commands\RequestConnection;
use Application\Network\Commands\RespondToConnection;
use Application\Network\Commands\UnblockMember;
use Application\Network\Commands\WithdrawConnection;
use Application\Network\Queries\ListMyConnections;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Shared\Bus\CommandBus;
use Shared\Bus\QueryBus;

final class NetworkConnectionController extends Controller
{
    public function __construct(
        private readonly CommandBus $commands,
        private readonly QueryBus $queries,
    ) {}

    public function index(Request $request): View
    {
        $tab = in_array($request->query('tab'), ['connections', 'received', 'sent', 'blocked'], true) ? $request->query('tab') : 'connections';
        $hub = $this->queries->ask(new ListMyConnections($request->user()->id));

        return view('network.connections', [
            'tab' => $tab,
            'accepted' => $hub->accepted,
            'received' => $hub->received,
            'sent' => $hub->sent,
            'blocked' => $hub->blocked,
            'viewer' => $hub->viewer,
            'tiers' => $hub->tiers,
            'tierNames' => $hub->tierNames,
        ]);
    }

    public function connect(NetworkConnectRequest $request, string $slug): RedirectResponse
    {
        $data = $request->validated();

        try {
            $this->commands->dispatch(new RequestConnection(
                fromUserId: $request->user()->id,
                toSlug: $slug,
                kind: $data['kind'],
                message: trim($data['message']),
                topic: isset($data['topic']) ? trim($data['topic']) : null,
                sectors: $data['sectors'] ?? [],
            ));
        } catch (RuleViolation $e) {
            if ($e->status() === 404) {
                throw $e;
            }

            return back()->withInput()->with('network_error', $e->getMessage());
        }

        return redirect()->route('network.show', $slug)->with('status', $data['kind'] === 'collaborate'
            ? 'Collaboration request sent.'
            : 'Connection request sent.');
    }

    public function respond(Request $request, Connection $connection): RedirectResponse
    {
        $data = $request->validate(['action' => ['required', 'in:accept,decline']]);

        try {
            $this->commands->dispatch(new RespondToConnection($connection->id, $request->user()->id, $data['action'] === 'accept'));
        } catch (RuleViolation $e) {
            return back()->with('network_error', $e->getMessage());
        }

        return redirect()->route('network.connections', ['tab' => $data['action'] === 'accept' ? 'connections' : 'received'])
            ->with('status', $data['action'] === 'accept' ? 'Connected. You can now message each other.' : 'Request declined.');
    }

    public function withdraw(Request $request, Connection $connection): RedirectResponse
    {
        try {
            $this->commands->dispatch(new WithdrawConnection($connection->id, $request->user()->id));
        } catch (RuleViolation $e) {
            return back()->with('network_error', $e->getMessage());
        }

        return redirect()->route('network.connections', ['tab' => 'sent'])->with('status', 'Request withdrawn.');
    }

    public function remove(Request $request, Connection $connection): RedirectResponse
    {
        try {
            $this->commands->dispatch(new RemoveConnection($connection->id, $request->user()->id));
        } catch (RuleViolation $e) {
            return back()->with('network_error', $e->getMessage());
        }

        return redirect()->route('network.connections')->with('status', 'Connection removed.');
    }

    public function block(Request $request, string $slug): RedirectResponse
    {
        try {
            $this->commands->dispatch(new BlockMember($request->user()->id, $slug));
        } catch (RuleViolation $e) {
            if ($e->status() === 404) {
                throw $e;
            }

            return back()->with('network_error', $e->getMessage());
        }

        return redirect()->route('network.connections', ['tab' => 'blocked'])->with('status', 'Member blocked. They can no longer see or contact you.');
    }

    public function unblock(Request $request, string $slug): RedirectResponse
    {
        try {
            $this->commands->dispatch(new UnblockMember($request->user()->id, $slug));
        } catch (RuleViolation $e) {
            if ($e->status() === 404) {
                throw $e;
            }

            return back()->with('network_error', $e->getMessage());
        }

        return redirect()->route('network.show', $slug)->with('status', 'Member unblocked.');
    }
}

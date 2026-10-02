<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Connection;
use Application\Network\Queries\AdminGetConnection;
use Application\Network\Queries\AdminListConnections;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Shared\Bus\QueryBus;

/** Read-only moderation overview of member connections and requests. */
final class NetworkAdminController extends Controller
{
    public function __construct(private readonly QueryBus $queries) {}

    public function index(Request $request): View
    {
        $status = $request->query('status');

        return view('admin.network.index', $this->queries->ask(new AdminListConnections(
            is_string($status) ? $status : null,
            max(1, (int) $request->query('page', 1)),
        )));
    }

    public function show(Connection $connection): View
    {
        return view('admin.network.show', ['connection' => $this->queries->ask(new AdminGetConnection($connection->id))]);
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Application\ApiProduct\Queries\GetDeveloperDocs;
use Illuminate\Contracts\View\View;
use Shared\Bus\QueryBus;

/** Public developer documentation, rendered from the OpenAPI spec. */
final class DevelopersController extends Controller
{
    public function show(QueryBus $queries): View
    {
        return view('developers', ['docs' => $queries->ask(new GetDeveloperDocs)]);
    }
}

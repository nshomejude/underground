<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\BridgesApiProduct;
use Application\ApiProduct\Queries\GetApiUsage;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

final class ApiUsageController extends Controller
{
    use BridgesApiProduct;

    public function show(Request $request): View
    {
        return view('account.api.usage', ['usage' => $this->query(new GetApiUsage($request->user()->id))]);
    }
}

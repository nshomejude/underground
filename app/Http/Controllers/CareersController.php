<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;

/**
 * Careers at the federation. Copy (why join, recruiting areas) lives in
 * lang/{fr,en}/pages.php; applications go to the careers mailbox.
 */
final class CareersController extends Controller
{
    public function index(): View
    {
        return view('careers.index', [
            'careersEmail' => 'careers@fecapme.example',
        ]);
    }
}

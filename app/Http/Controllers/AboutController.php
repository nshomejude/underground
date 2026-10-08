<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Application\Content\Queries\ListPartnerCategories;
use Illuminate\Contracts\View\View;

/**
 * The À propos hub: who FECAPME is, mission & vision, history, mandate, values,
 * impact and institutional partners. Copy lives in lang/{fr,en}/pages.php; the
 * partner categories come from the admin-managed PartnerCategory catalogue.
 */
final class AboutController extends Controller
{
    public function __construct(private readonly ListPartnerCategories $partners) {}

    public function index(): View
    {
        return view('about.index', [
            'partnerCategories' => array_map(
                static fn ($category) => $category->toArray(),
                ($this->partners)(),
            ),
        ]);
    }
}

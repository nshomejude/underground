<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\MediaLibrary;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Admin > Content > Media library: replace the INTERIM photos of the public pages,
 * one named slot at a time, with a credit/licence line per upload.
 */
final class MediaLibraryAdminController extends Controller
{
    public function __construct(private readonly MediaLibrary $media) {}

    public function index(): View
    {
        $groups = [];
        foreach (MediaLibrary::slots() as $slot => [$label, $group, $fallback]) {
            $groups[$group][$slot] = [
                'label' => $label,
                'fallback' => $fallback,
                'url' => $this->media->url($slot),
                'replacement' => $this->media->replacement($slot),
            ];
        }

        return view('admin.media.index', ['groups' => $groups]);
    }

    public function store(Request $request, string $slot): RedirectResponse
    {
        $this->known($slot);
        $data = $request->validate([
            'image' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'mimetypes:image/jpeg,image/png,image/webp', 'max:'.(int) config('media_slots.max_kb', 8192), 'dimensions:min_width=200,min_height=100'],
            'credit' => ['required', 'string', 'min:3', 'max:300'],
        ], [], ['image' => __('admin_content.media.image'), 'credit' => __('admin_content.media.credit')]);

        try {
            $this->media->replace($slot, $request->file('image'), trim($data['credit']), $request->user()?->id);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['image' => $e->getMessage()]);
        }

        return redirect()->route('admin.media.index')->with('status', __('admin_content.media.saved'));
    }

    public function destroy(string $slot): RedirectResponse
    {
        $this->known($slot);
        $this->media->reset($slot);

        return redirect()->route('admin.media.index')->with('status', __('admin_content.media.reset_done'));
    }

    private function known(string $slot): void
    {
        if (! MediaLibrary::exists($slot)) {
            throw new NotFoundHttpException;
        }
    }
}

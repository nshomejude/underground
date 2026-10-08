<?php

declare(strict_types=1);

namespace Interfaces\Http\Projects;

use Domain\Projects\ProgrammeFileRules;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Infrastructure\Projects\Models\ProgrammeFile;
use Infrastructure\Projects\ProjectsAccess;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * GET /projects/{slug}/files/{file}: streams a programme file of a public programme.
 * The file is looked up by id within that programme (no path from the request ever
 * reaches the disk). Images are shown inline; everything else downloads.
 */
final class ProgrammeFileController extends Controller
{
    public function show(string $slug, int $file, ProjectsAccess $access): StreamedResponse
    {
        try {
            $project = $access->visible($slug);
        } catch (RuleViolation) {
            throw new NotFoundHttpException;
        }

        $row = ProgrammeFile::query()->whereKey($file)->where('project_id', $project->id)->first();
        if ($row === null || ! $row->hasFile() || ! Storage::disk((string) $row->disk)->exists((string) $row->path)) {
            throw new NotFoundHttpException;
        }

        $mime = (string) ($row->mime ?: 'application/octet-stream');
        $inline = in_array($mime, ProgrammeFileRules::IMAGE_MIMES, true);
        $ext = pathinfo((string) $row->path, PATHINFO_EXTENSION);
        $name = Str::slug((string) ($row->title ?: $row->kind)).($ext !== '' ? '.'.$ext : '');

        $headers = [
            'Content-Type' => $mime,
            'Content-Length' => (string) Storage::disk((string) $row->disk)->size((string) $row->path),
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
            'Cache-Control' => 'public, max-age=3600',
        ];

        return Storage::disk((string) $row->disk)->response(
            (string) $row->path,
            $name,
            $headers,
            $inline ? 'inline' : 'attachment',
        );
    }
}

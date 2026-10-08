<?php

declare(strict_types=1);

namespace Interfaces\Http\Projects;

use App\Http\Controllers\Concerns\ReportsRuleViolations;
use App\Support\ImageResizer;
use Application\Projects\Commands\AttachProgrammeFile;
use Application\Projects\Commands\RemoveProgrammeFile;
use Domain\Projects\ProgrammeFileRules;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Infrastructure\Projects\Models\FundedProject;
use Shared\Bus\CommandBus;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * /admin/projects/{slug}/programme-files: upload the brochure (PDF), video poster,
 * documents and partner logos of a programme. Bytes go to the private documents disk
 * under a random name; images are re-encoded (resized, metadata stripped).
 */
final class ProgrammeFileAdminController extends Controller
{
    use ReportsRuleViolations;

    /** Bounding boxes of re-encoded images. */
    private const IMAGE_BOX = [ProgrammeFileRules::POSTER => [1600, 900], ProgrammeFileRules::PARTNER => [480, 200]];

    private const EXTENSIONS = [
        ProgrammeFileRules::BROCHURE => 'pdf',
        ProgrammeFileRules::POSTER => 'jpg,jpeg,png,webp',
        ProgrammeFileRules::PARTNER => 'jpg,jpeg,png,webp',
        ProgrammeFileRules::DOCUMENT => 'pdf,doc,docx,xls,xlsx,pptx,jpg,jpeg,png,webp',
    ];

    public function __construct(private readonly CommandBus $commands) {}

    public function store(Request $request, string $project): RedirectResponse
    {
        $id = $this->projectId($project);
        $kind = (string) $request->input('kind');
        $data = $request->validate([
            'kind' => ['required', Rule::in(ProgrammeFileRules::KINDS)],
            'file' => [
                Rule::requiredIf($kind !== ProgrammeFileRules::PARTNER), 'nullable', 'file',
                'max:'.ProgrammeFileRules::maxKb(in_array($kind, ProgrammeFileRules::KINDS, true) ? $kind : ProgrammeFileRules::DOCUMENT),
                'mimes:'.(self::EXTENSIONS[$kind] ?? 'pdf'),
            ],
            'title' => [Rule::requiredIf($kind === ProgrammeFileRules::DOCUMENT), 'nullable', 'string', 'max:200'],
            'partner_name' => [Rule::requiredIf($kind === ProgrammeFileRules::PARTNER), 'nullable', 'string', 'max:200'],
            'partner_url' => ['nullable', 'url:https', 'max:500'],
        ]);

        $file = $request->file('file');
        $stored = $file instanceof UploadedFile ? $this->storeUpload($file, $kind, $id) : null;

        try {
            $this->commands->dispatch(new AttachProgrammeFile(
                actorId: (int) $request->user()->id,
                projectId: $id,
                kind: $kind,
                disk: $stored['disk'] ?? null,
                path: $stored['path'] ?? null,
                mime: $stored['mime'] ?? null,
                size: $stored['size'] ?? null,
                originalName: $file instanceof UploadedFile ? $file->getClientOriginalName() : null,
                title: $kind === ProgrammeFileRules::PARTNER ? ($data['partner_name'] ?? null) : ($data['title'] ?? null),
                partnerUrl: $kind === ProgrammeFileRules::PARTNER ? ($data['partner_url'] ?? null) : null,
            ));
        } catch (RuleViolation $violation) {
            throw $this->asValidationError($violation);
        }

        return redirect()->to(route('admin.projects.transparency.show', $project).'#programme-files')
            ->with('status', __('programmes.files.saved'));
    }

    public function destroy(Request $request, string $project, int $file): RedirectResponse
    {
        $id = $this->projectId($project);

        try {
            $this->commands->dispatch(new RemoveProgrammeFile((int) $request->user()->id, $id, $file));
        } catch (RuleViolation $violation) {
            throw $violation->status() === 404 ? new NotFoundHttpException : $violation;
        }

        return redirect()->to(route('admin.projects.transparency.show', $project).'#programme-files')
            ->with('status', __('programmes.files.removed'));
    }

    /** @return array{disk: string, path: string, mime: string, size: int} */
    private function storeUpload(UploadedFile $file, string $kind, int $projectId): array
    {
        // Sniffed from the bytes (finfo), never the client's Content-Type or the file name.
        $mime = (string) ((new \finfo(FILEINFO_MIME_TYPE))->file((string) $file->getRealPath()) ?: '');
        if (! in_array($mime, ProgrammeFileRules::allowedMimes($kind), true)) {
            throw ValidationException::withMessages(['file' => __('programmes.files.bad_type')]);
        }

        $bytes = (string) file_get_contents($file->getRealPath());
        $ext = strtolower($file->guessExtension() ?: 'bin');
        if (isset(self::IMAGE_BOX[$kind])) {
            [$w, $h] = self::IMAGE_BOX[$kind];
            $image = ImageResizer::fit($bytes, $w, $h, keepAlpha: $kind === ProgrammeFileRules::PARTNER);
            if ($image === null && extension_loaded('gd')) {
                throw ValidationException::withMessages(['file' => __('programmes.files.bad_image')]);
            }
            if ($image !== null) {
                [$bytes, $mime, $ext] = [$image['bytes'], $image['mime'], $image['extension']];
            }
        }

        $disk = (string) config('filesystems.documents_disk', 'local');
        $path = 'programmes/'.$projectId.'/'.$kind.'-'.Str::random(24).'.'.$ext;
        Storage::disk($disk)->put($path, $bytes);

        return ['disk' => $disk, 'path' => $path, 'mime' => $mime, 'size' => strlen($bytes)];
    }

    private function projectId(string $slug): int
    {
        return (int) (FundedProject::query()->where('slug', $slug)->value('id') ?? throw new NotFoundHttpException);
    }
}

<?php

declare(strict_types=1);

namespace Application\Companies\Commands;

use Application\Companies\Support\CompanyAccess;
use Domain\Companies\Events\CompanyUpdated;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Shared\Outbox\Outbox;

final class ChangeCompanyLogoHandler
{
    private const TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    private const MAX_BYTES = 2 * 1024 * 1024;

    public function __construct(
        private readonly CompanyAccess $access,
        private readonly Outbox $outbox,
    ) {}

    public function __invoke(ChangeCompanyLogo $command): ?string
    {
        $company = $this->access->manage($command->companyId, $command->actorId);
        $disk = Storage::disk((string) config('companies.logos_disk', 'public'));
        $old = $company->logo_path;
        $new = null;

        if ($command->localPath !== null) {
            if (! is_file($command->localPath)) {
                throw RuleViolation::invalid('The upload could not be read.', 'logo');
            }
            $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($command->localPath);
            $ext = self::TYPES[$mime] ?? throw RuleViolation::invalid('Upload a JPEG, PNG or WebP image.', 'logo');
            if ((int) filesize($command->localPath) > self::MAX_BYTES || @getimagesize($command->localPath) === false) {
                throw RuleViolation::invalid('The logo must be an image of at most 2 MB.', 'logo');
            }

            $new = 'company-logos/'.$company->id.'/'.Str::uuid().'.'.$ext;
            $disk->put($new, (string) file_get_contents($command->localPath));
        }

        $company->forceFill(['logo_path' => $new])->save();
        $this->outbox->record(new CompanyUpdated($company->id, $company->ownerId(), 'logo', $command->actorId));

        if ($old !== null) {
            DB::afterCommit(static fn () => $disk->delete($old));
        }

        return $new;
    }
}

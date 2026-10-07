<?php

declare(strict_types=1);

namespace Application\Petitions\Support;

use Domain\Petitions\Events\PetitionCertificateIssued;
use Infrastructure\Petitions\Models\PetitionCertificateModel;
use Infrastructure\Petitions\Models\PetitionModel;
use Infrastructure\Petitions\Models\PetitionSignatureModel;
use Shared\Certificates\CertificateIssuer;
use Shared\Outbox\Outbox;

/**
 * Issues the two petition certificates through the shared CertificateIssuer:
 * the whole-petition record (count, dates, signatory annex, content hash, QR) and
 * a participation certificate per signer. Both are idempotent; call inside the command's transaction.
 */
final class PetitionCertificates
{
    public function __construct(
        private readonly CertificateIssuer $issuer,
        private readonly Outbox $outbox,
    ) {}

    /** @return list<array{name: string, role: ?string, signed_at: string}> */
    public static function signatories(PetitionModel $petition): array
    {
        return PetitionSignatureModel::query()->where('petition_id', $petition->id)->whereNull('revoked_at')
            ->orderBy('signed_at')->orderBy('id')->get()
            ->map(static fn (PetitionSignatureModel $s): array => [
                'name' => $s->signer_name,
                'role' => $s->signer_role,
                'signed_at' => $s->signed_at->utc()->format('Y-m-d\TH:i:s\Z'),
            ])->all();
    }

    /**
     * The canonical content the record hash commits to.
     *
     * @return array<string, mixed>
     */
    public static function canonical(PetitionModel $petition): array
    {
        return [
            'petition' => $petition->slug,
            'title' => $petition->title,
            'demands' => $petition->demands,
            'target_authority' => $petition->target_authority,
            'opened_at' => $petition->opened_at?->utc()->format('Y-m-d\TH:i:s\Z'),
            'closed_at' => $petition->closed_at?->utc()->format('Y-m-d\TH:i:s\Z'),
            'signature_goal' => $petition->signature_goal,
            'signatories' => self::signatories($petition),
        ];
    }

    public function issueRecord(PetitionModel $petition, ?int $actorId): PetitionCertificateModel
    {
        $existing = PetitionCertificateModel::query()->where('petition_id', $petition->id)
            ->where('kind', PetitionCertificateModel::RECORD)->first();

        if ($existing !== null) {
            return $existing;
        }

        $canonical = self::canonical($petition);
        $count = count($canonical['signatories']);

        return $this->create($petition, null, $actorId, PetitionCertificateModel::RECORD, $this->issuer->contentHash($canonical), $count, 'petitions.certificate', [
            'petition' => $petition,
            'signatories' => $canonical['signatories'],
            'signatures' => $count,
        ]);
    }

    public function issueSignatory(PetitionModel $petition, PetitionSignatureModel $signature, ?int $actorId): PetitionCertificateModel
    {
        $existing = PetitionCertificateModel::query()->where('signature_id', $signature->id)->first();

        if ($existing !== null) {
            return $existing;
        }

        $hash = $this->issuer->contentHash([
            'petition' => $petition->slug,
            'title' => $petition->title,
            'signer' => $signature->signer_name,
            'role' => $signature->signer_role,
            'signed_at' => $signature->signed_at->utc()->format('Y-m-d\TH:i:s\Z'),
        ]);

        return $this->create($petition, $signature, $actorId, PetitionCertificateModel::SIGNATORY, $hash, $petition->signatures_count, 'petitions.participation-certificate', [
            'petition' => $petition,
            'signature' => $signature,
        ]);
    }

    /** @param array<string, mixed> $data */
    private function create(PetitionModel $petition, ?PetitionSignatureModel $signature, ?int $actorId, string $kind, string $hash, int $count, string $view, array $data): PetitionCertificateModel
    {
        $token = $this->issuer->newToken();

        $certificate = PetitionCertificateModel::query()->create([
            'petition_id' => $petition->id,
            'signature_id' => $signature?->id,
            'kind' => $kind,
            'verify_token' => $token,
            'content_hash' => $hash,
            'signatures_count' => $count,
            'issued_at' => now(),
        ]);

        $serial = sprintf('%s-%s-%06d', $kind === PetitionCertificateModel::RECORD ? 'PET' : 'PES', now()->format('Y'), $certificate->id);
        $certificate->serial = $serial;

        $issued = $this->issuer->issue($view, $data + [
            'certificate' => $certificate,
            'serial' => $serial,
            'contentHash' => $hash,
        ], 'petitions/'.$petition->id, $token);

        $certificate->forceFill([
            'serial' => $serial,
            'pdf_path' => $issued->path,
            'pdf_sha256' => $issued->sha256,
            'signature' => $issued->signature,
        ])->save();

        $this->outbox->record(new PetitionCertificateIssued((string) $certificate->id, $actorId !== null ? (string) $actorId : null, [
            'certificate_id' => (string) $certificate->id,
            'petition_id' => (string) $petition->id,
            'verify_token' => $token,
            'kind' => $kind,
            // Owner for webhook delivery: the signatory, or the petition's author for the record.
            'member_id' => (int) ($signature?->user_id ?? $petition->created_by),
        ]));

        return $certificate;
    }
}

<?php

declare(strict_types=1);

namespace Infrastructure\Petitions\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $petition_id
 * @property ?int $signature_id
 * @property string $kind
 * @property ?string $serial
 * @property string $verify_token
 * @property string $content_hash
 * @property ?string $pdf_path
 * @property ?string $pdf_sha256
 * @property ?string $signature
 * @property int $signatures_count
 * @property Carbon $issued_at
 * @property ?Carbon $revoked_at
 */
final class PetitionCertificateModel extends Model
{
    public const RECORD = 'petition_record';

    public const SIGNATORY = 'signatory';

    protected $table = 'petition_certificates';

    /** @var list<string> */
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'issued_at' => 'datetime',
            'revoked_at' => 'datetime',
            'signatures_count' => 'integer',
        ];
    }

    public function petition(): BelongsTo
    {
        return $this->belongsTo(PetitionModel::class, 'petition_id');
    }

    public function signatureRow(): BelongsTo
    {
        return $this->belongsTo(PetitionSignatureModel::class, 'signature_id');
    }
}

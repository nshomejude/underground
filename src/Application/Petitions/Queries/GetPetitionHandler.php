<?php

declare(strict_types=1);

namespace Application\Petitions\Queries;

use Domain\Petitions\PetitionStatus;
use Domain\Shared\Contracts\CompanyStanding;
use Domain\Shared\Exceptions\RuleViolation;
use Infrastructure\Petitions\Models\PetitionCertificateModel;
use Infrastructure\Petitions\Models\PetitionModel;
use Infrastructure\Petitions\Models\PetitionSignatureModel;

final class GetPetitionHandler
{
    public function __construct(private readonly CompanyStanding $standing) {}

    public function __invoke(GetPetition $query): PetitionView
    {
        $petition = is_int($query->key) || ctype_digit($query->key)
            ? PetitionModel::query()->find((int) $query->key)
            : PetitionModel::query()->where('slug', $query->key)->first();

        if ($petition === null || ! self::visible($petition, $query->viewerId, $query->admin)) {
            throw RuleViolation::notFound('Petition not found.');
        }

        $mine = $query->viewerId === null ? null : PetitionSignatureModel::query()
            ->where('petition_id', $petition->id)->where('user_id', $query->viewerId)->whereNull('revoked_at')->first();

        $record = PetitionCertificateModel::query()->where('petition_id', $petition->id)
            ->where('kind', PetitionCertificateModel::RECORD)->first();

        $open = $petition->status === PetitionStatus::Open->value && $petition->closes_at->isFuture();
        $certifiable = $petition->toDomain()->isCertifiable();

        return new PetitionView(
            petition: $petition,
            mySignature: $mine,
            recordCertificate: $record,
            canSign: $open && $query->viewerId !== null && $mine === null && $this->standing->isInGoodStanding($query->viewerId),
            canDownloadRecord: $record !== null && $record->revoked_at === null
                && ($query->admin || $mine !== null || $petition->created_by === $query->viewerId),
            canDownloadParticipation: $certifiable && $mine !== null,
        );
    }

    public static function visible(PetitionModel $petition, ?int $viewerId, bool $admin): bool
    {
        return $admin || $petition->isPublic() || ($viewerId !== null && $petition->created_by === $viewerId);
    }
}

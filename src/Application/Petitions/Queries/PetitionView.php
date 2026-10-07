<?php

declare(strict_types=1);

namespace Application\Petitions\Queries;

use Infrastructure\Petitions\Models\PetitionCertificateModel;
use Infrastructure\Petitions\Models\PetitionModel;
use Infrastructure\Petitions\Models\PetitionSignatureModel;

final readonly class PetitionView
{
    public function __construct(
        public PetitionModel $petition,
        public ?PetitionSignatureModel $mySignature,
        public ?PetitionCertificateModel $recordCertificate,
        public bool $canSign,
        /** The viewer may download the record certificate (author, signer or admin). */
        public bool $canDownloadRecord,
        public bool $canDownloadParticipation,
    ) {}
}

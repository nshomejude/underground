<?php

declare(strict_types=1);

namespace Domain\Fees;

/** What a member may ask FECAPME to print, and which printing options apply to it. */
enum PrintDocument: string
{
    case MembershipCertificate = 'membership_certificate';
    case PetitionCertificate = 'petition_certificate';
    case MembershipCard = 'membership_card';

    /** @return list<string> fee codes */
    public function options(): array
    {
        return match ($this) {
            self::MembershipCertificate, self::PetitionCertificate => [FeeCode::CERTIFICATE_SECURITY_PAPER, FeeCode::CERTIFICATE_FRAMED],
            self::MembershipCard => [FeeCode::CARD_PRINT],
        };
    }

    public function allows(string $feeCode): bool
    {
        return in_array($feeCode, $this->options(), true);
    }

    public function label(): string
    {
        return match ($this) {
            self::MembershipCertificate => 'Membership certificate',
            self::PetitionCertificate => 'Petition participation certificate',
            self::MembershipCard => 'Membership card',
        };
    }

    /** Petition certificates name the petition they belong to. */
    public function needsReference(): bool
    {
        return $this === self::PetitionCertificate;
    }
}

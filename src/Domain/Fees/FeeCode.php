<?php

declare(strict_types=1);

namespace Domain\Fees;

use Domain\Shared\Exceptions\RuleViolation;

/**
 * The only fees FECAPME charges, and the InitiatePayment purpose each one is collected under.
 * Revenue split (fees agent B) keys on these purposes: do not invent others.
 */
final class FeeCode
{
    public const REGISTRATION = 'registration_fee';

    public const MEMBERSHIP = 'membership_fee';

    public const CERTIFICATE_SECURITY_PAPER = 'certificate_print_security_paper';

    public const CERTIFICATE_FRAMED = 'certificate_print_framed';

    public const CARD_PRINT = 'card_print';

    public const ALL = [self::REGISTRATION, self::MEMBERSHIP, self::CERTIFICATE_SECURITY_PAPER, self::CERTIFICATE_FRAMED, self::CARD_PRINT];

    /** Flat-priced printing services (admin-editable rows in fee_prices). */
    public const PRINTING = [self::CERTIFICATE_SECURITY_PAPER, self::CERTIFICATE_FRAMED, self::CARD_PRINT];

    public const PURPOSE_REGISTRATION = 'registration';

    public const PURPOSE_DUES = 'dues';

    public const PURPOSE_CERTIFICATE_PRINTING = 'certificate_printing';

    public const PURPOSE_CARD_PRINTING = 'card_printing';

    public const PAYABLE_REGISTRATION_INVOICE = 'registration_invoice';

    public const PAYABLE_PRINT_REQUEST = 'print_request';

    public static function purposeFor(string $code): string
    {
        return match ($code) {
            self::REGISTRATION => self::PURPOSE_REGISTRATION,
            self::MEMBERSHIP => self::PURPOSE_DUES,
            self::CERTIFICATE_SECURITY_PAPER, self::CERTIFICATE_FRAMED => self::PURPOSE_CERTIFICATE_PRINTING,
            self::CARD_PRINT => self::PURPOSE_CARD_PRINTING,
            default => throw RuleViolation::invalid('Unknown fee code.', 'fee_code'),
        };
    }

    public static function isPrinting(string $code): bool
    {
        return in_array($code, self::PRINTING, true);
    }
}

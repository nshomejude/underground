<?php

declare(strict_types=1);

namespace Application\Benefits\Support;

use Infrastructure\Benefits\Models\Voucher;

/** Unguessable voucher codes (FB-XXXX-XXXX, no look-alike characters) and verify tokens. */
final class VoucherCodes
{
    private const ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    public function code(): string
    {
        do {
            $code = 'FB-'.$this->chunk(4).'-'.$this->chunk(4);
        } while (Voucher::query()->where('code', $code)->exists());

        return $code;
    }

    public function token(): string
    {
        return bin2hex(random_bytes(20));
    }

    public static function normalise(string $code): string
    {
        return strtoupper(preg_replace('/\s+/', '', $code) ?? '');
    }

    private function chunk(int $length): string
    {
        $out = '';
        for ($i = 0; $i < $length; $i++) {
            $out .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return $out;
    }
}

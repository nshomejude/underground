<?php

declare(strict_types=1);

namespace Interfaces\Http\Api\V1\Benefits;

use Shared\Api\OpenApi\Operation;

/** OpenAPI operations contributed by the Benefits context. */
final class OpenApiOperations
{
    /** @return list<Operation> */
    public static function all(): array
    {
        $str = ['type' => 'string'];
        $voucher = ['type' => 'object', 'properties' => [
            'id' => ['type' => 'integer'], 'code' => $str, 'status' => ['type' => 'string', 'enum' => ['issued', 'redeemed', 'cancelled', 'expired']],
            'verify_url' => $str, 'issued_at' => $str, 'expires_at' => $str, 'redeemed_at' => $str,
        ]];

        return [
            new Operation('GET', '/benefits', 'listBenefits', 'Open benefits your tier includes, with eligibility', ['Benefits'], 'benefits:read', paginated: true, parameters: [
                ['name' => 'category', 'in' => 'query', 'schema' => $str],
            ]),
            new Operation('GET', '/benefits/{benefit}', 'getBenefit', 'One open benefit (id or slug) with your eligibility', ['Benefits'], 'benefits:read', responses: [
                200 => ['description' => 'OK'], 404 => ['description' => 'Not found or not visible'],
            ]),
            new Operation('POST', '/benefits/{benefit}/claim', 'claimBenefit', 'Claim a voucher for a benefit', ['Benefits'], 'benefits:write', responses: [
                201 => ['description' => 'Voucher issued', 'schema' => ['type' => 'object', 'properties' => ['data' => $voucher]]],
                403 => ['description' => 'Tier or standing does not permit'],
                404 => ['description' => 'Benefit not found'],
                409 => ['description' => 'Not available, sold out or per-member cap reached'],
            ]),
            new Operation('GET', '/vouchers/me', 'listMyVouchers', 'Your vouchers', ['Benefits'], 'benefits:read', paginated: true),
            new Operation('POST', '/vouchers/redeem', 'redeemVoucher', "Redeem a voucher by code (the benefit's partner operator or staff)", ['Benefits'], 'benefits:redeem', requestSchema: [
                'type' => 'object', 'required' => ['code'], 'properties' => ['code' => $str, 'note' => $str],
            ], responses: [
                200 => ['description' => 'Redeemed'],
                404 => ['description' => 'Unknown code, or not one of your benefits'],
                409 => ['description' => 'Already redeemed, cancelled or expired'],
            ]),
        ];
    }
}

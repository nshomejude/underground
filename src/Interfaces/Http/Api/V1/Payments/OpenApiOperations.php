<?php

declare(strict_types=1);

namespace Interfaces\Http\Api\V1\Payments;

use Application\Payments\Commands\InitiatePayment;
use Shared\Api\OpenApi\Operation;
use Shared\Api\OpenApi\Registry;

/** OpenAPI operations and schemas of /api/v1/payments. */
final class OpenApiOperations
{
    public static function register(Registry $registry): void
    {
        $ref = ['$ref' => '#/components/schemas/Payment'];

        $registry->schema('Payment', [
            'type' => 'object',
            'required' => ['id', 'status', 'purpose', 'amount_minor', 'currency', 'channel'],
            'properties' => [
                'id' => ['type' => 'string', 'description' => 'ULID'],
                'status' => ['type' => 'string', 'enum' => ['pending', 'processing', 'succeeded', 'failed', 'expired', 'refunded']],
                'purpose' => ['type' => 'string', 'enum' => InitiatePayment::PURPOSES],
                'payable_type' => ['type' => 'string'],
                'payable_id' => ['type' => 'string'],
                'member_id' => ['type' => ['integer', 'null']],
                'amount_minor' => ['type' => 'integer', 'description' => 'Integer minor units; XAF has none, so 5000 = 5000 XAF'],
                'currency' => ['type' => 'string', 'example' => 'XAF'],
                'channel' => ['type' => 'string', 'enum' => ['mtn_momo', 'orange_money', 'manual']],
                'provider' => ['type' => 'string'],
                'msisdn' => ['type' => ['string', 'null'], 'description' => 'Masked payer number'],
                'description' => ['type' => 'string'],
                'redirect_url' => ['type' => ['string', 'null'], 'description' => 'Send the payer here when set (Orange web payment)'],
                'failure_reason' => ['type' => ['string', 'null']],
                'provider_transaction_id' => ['type' => ['string', 'null']],
                'refunded_amount_minor' => ['type' => ['integer', 'null']],
                'expires_at' => ['type' => ['string', 'null'], 'format' => 'date-time'],
                'succeeded_at' => ['type' => ['string', 'null'], 'format' => 'date-time'],
                'refunded_at' => ['type' => ['string', 'null'], 'format' => 'date-time'],
                'created_at' => ['type' => 'string', 'format' => 'date-time'],
                'updated_at' => ['type' => 'string', 'format' => 'date-time'],
            ],
        ]);

        $registry->add(
            new Operation('GET', '/payments', 'listPayments', 'List your payments, newest first',
                tags: ['Payments'], scope: 'payments:read', paginated: true,
                parameters: [['name' => 'status', 'in' => 'query', 'required' => false, 'schema' => ['type' => 'string']]],
                responses: [200 => ['description' => 'A page of payments', 'schema' => ['type' => 'object', 'properties' => [
                    'data' => ['type' => 'array', 'items' => $ref], 'meta' => ['type' => 'object'],
                ]]]]),
            new Operation('GET', '/payments/{id}', 'getPayment', 'Get one of your payments (poll until it leaves pending/processing)',
                tags: ['Payments'], scope: 'payments:read',
                responses: [200 => ['description' => 'The payment', 'schema' => ['type' => 'object', 'properties' => ['data' => $ref]]], 404 => ['description' => 'Not found']]),
            new Operation('POST', '/payments', 'createPayment', 'Start a mobile-money payment (the payer approves on their phone)',
                tags: ['Payments'], scope: 'payments:write',
                requestSchema: [
                    'type' => 'object',
                    'required' => ['purpose', 'amount_minor', 'msisdn'],
                    'properties' => [
                        'purpose' => ['type' => 'string', 'enum' => array_values((array) config('payments.api_purposes', ['donation']))],
                        'payable_type' => ['type' => 'string'],
                        'payable_id' => ['type' => 'string'],
                        'amount_minor' => ['type' => 'integer', 'minimum' => 1],
                        'currency' => ['type' => 'string', 'enum' => ['XAF']],
                        'channel' => ['type' => 'string', 'enum' => ['mtn_momo', 'orange_money'], 'description' => 'Omit to detect from the number'],
                        'msisdn' => ['type' => 'string', 'example' => '677123456'],
                        'description' => ['type' => 'string', 'maxLength' => 255],
                    ],
                ],
                responses: [201 => ['description' => 'Payment started', 'schema' => ['type' => 'object', 'properties' => ['data' => $ref]]], 409 => ['description' => 'Idempotency key reused with different terms']]),
        );
    }
}

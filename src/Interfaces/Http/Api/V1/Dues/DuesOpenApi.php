<?php

declare(strict_types=1);

namespace Interfaces\Http\Api\V1\Dues;

use Shared\Api\OpenApi\Operation;

/** OpenAPI operations for dues, subscriptions and plan checkout. */
final class DuesOpenApi
{
    /** @return list<Operation> */
    public static function all(): array
    {
        $str = ['type' => 'string'];
        $int = ['type' => 'integer'];
        $invoice = ['type' => 'object', 'properties' => [
            'id' => $int, 'number' => $str, 'year' => $int, 'tier' => $str, 'amount_minor' => $int, 'currency' => $str,
            'status' => ['type' => 'string', 'enum' => ['issued', 'overdue', 'paid', 'waived']],
            'due_date' => ['type' => 'string', 'format' => 'date'], 'grace_until' => ['type' => 'string', 'format' => 'date'],
            'issued_at' => ['type' => 'string', 'format' => 'date-time'], 'paid_at' => ['type' => ['string', 'null'], 'format' => 'date-time'],
            'intent_id' => ['type' => ['string', 'null']],
        ]];
        $pay = ['type' => 'object', 'required' => ['msisdn'], 'properties' => [
            'msisdn' => ['type' => 'string', 'example' => '+237670000000'],
            'channel' => ['type' => 'string', 'enum' => ['mtn_momo', 'orange_money']],
        ]];
        $started = [202 => ['description' => 'Payment started; follow status_url', 'schema' => ['type' => 'object', 'properties' => [
            'data' => ['type' => 'object', 'properties' => ['intent_id' => $str, 'status_url' => $str]],
        ]]], 404 => ['description' => 'Not found']];

        return [
            new Operation('GET', '/dues', 'listDues', 'Your dues invoices, newest first', ['Dues'], 'dues:read', paginated: true,
                responses: [200 => ['description' => 'OK', 'schema' => ['type' => 'object', 'properties' => ['data' => ['type' => 'array', 'items' => $invoice]]]]]),
            new Operation('GET', '/dues/{id}', 'getDuesInvoice', 'One of your dues invoices', ['Dues'], 'dues:read',
                responses: [200 => ['description' => 'OK', 'schema' => ['type' => 'object', 'properties' => ['data' => $invoice]]], 404 => ['description' => 'Not found']]),
            new Operation('POST', '/dues/{id}/pay', 'payDuesInvoice', 'Pay an open invoice by mobile money', ['Dues'], 'dues:write', requestSchema: $pay, responses: $started),
            new Operation('GET', '/subscriptions/me', 'getMySubscriptions', 'Your current paid plan and subscription history', ['Plans'], 'subscriptions:read'),
            new Operation('POST', '/plans/{id}/checkout', 'checkoutPlan', 'Buy or renew a plan sold online (XAF)', ['Plans'], 'plans:write', requestSchema: $pay, responses: $started),
        ];
    }
}

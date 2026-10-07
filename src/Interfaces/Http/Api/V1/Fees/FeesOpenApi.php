<?php

declare(strict_types=1);

namespace Interfaces\Http\Api\V1\Fees;

use Domain\Fees\FeeCode;
use Domain\Fees\PrintDocument;
use Domain\Fees\PrintRequestStatus;
use Shared\Api\OpenApi\Operation;

/** OpenAPI operations for the fee schedule and print requests. */
final class FeesOpenApi
{
    /** @return array<string, mixed> */
    public static function printRequestSchema(): array
    {
        $str = ['type' => 'string'];
        $int = ['type' => 'integer'];
        $nullable = ['type' => ['string', 'null']];

        return ['type' => 'object', 'properties' => [
            'id' => $int,
            'document' => ['type' => 'string', 'enum' => array_column(PrintDocument::cases(), 'value')],
            'document_label' => $str, 'document_ref' => $nullable,
            'fee_code' => ['type' => 'string', 'enum' => FeeCode::PRINTING],
            'amount_minor' => $int, 'currency' => $str, 'amount_display' => ['type' => 'string', 'example' => '10 000 FCFA'],
            'status' => ['type' => 'string', 'enum' => array_column(PrintRequestStatus::cases(), 'value')],
            'delivery_method' => ['type' => 'string', 'enum' => ['pickup', 'delivery']],
            'delivery_address' => $nullable, 'delivery_phone' => $nullable, 'intent_id' => $nullable,
            'paid_at' => ['type' => ['string', 'null'], 'format' => 'date-time'],
            'created_at' => ['type' => 'string', 'format' => 'date-time'], 'updated_at' => ['type' => 'string', 'format' => 'date-time'],
        ]];
    }

    /** @return list<Operation> */
    public static function all(): array
    {
        $ref = ['$ref' => '#/components/schemas/PrintRequest'];
        $one = [200 => ['description' => 'OK', 'schema' => ['type' => 'object', 'properties' => ['data' => $ref]]], 404 => ['description' => 'Not found']];
        $amount = ['type' => 'object', 'properties' => ['fee_code' => ['type' => 'string'], 'amount_minor' => ['type' => 'integer'], 'currency' => ['type' => 'string']]];
        $pay = ['type' => 'object', 'required' => ['msisdn'], 'properties' => [
            'msisdn' => ['type' => 'string', 'example' => '+237670000000'],
            'channel' => ['type' => 'string', 'enum' => ['mtn_momo', 'orange_money']],
        ]];
        $started = [202 => ['description' => 'Payment started; follow status_url', 'schema' => ['type' => 'object', 'properties' => [
            'data' => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer'], 'intent_id' => ['type' => 'string'], 'status_url' => ['type' => 'string']]],
        ]]], 404 => ['description' => 'Not found'], 422 => ['description' => 'Validation failed']];
        $order = ['type' => 'object', 'required' => ['document', 'fee_code', 'msisdn'], 'properties' => [
            'document' => ['type' => 'string', 'enum' => array_column(PrintDocument::cases(), 'value')],
            'document_ref' => ['type' => 'string', 'description' => 'Petition id for petition_certificate'],
            'fee_code' => ['type' => 'string', 'enum' => FeeCode::PRINTING],
            'delivery_method' => ['type' => 'string', 'enum' => ['pickup', 'delivery'], 'default' => 'pickup'],
            'delivery_address' => ['type' => 'string'], 'delivery_phone' => ['type' => 'string'],
        ] + $pay['properties']];

        return [
            new Operation('GET', '/fees', 'getFeeSchedule', 'Registration and membership fee per membership tier (XAF)', ['Fees'], 'fees:read',
                responses: [200 => ['description' => 'OK', 'schema' => ['type' => 'object', 'properties' => ['data' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => [
                    'tier' => ['type' => 'string'], 'name' => ['type' => 'string'], 'registration_fee' => $amount, 'membership_fee' => $amount,
                ]]]]]]]),
            new Operation('GET', '/print-requests/options', 'getPrintOptions', 'Printable documents, printing options and prices', ['Printing'], 'printing:read'),
            new Operation('GET', '/print-requests', 'listPrintRequests', 'Your print requests, newest first', ['Printing'], 'printing:read', paginated: true,
                responses: [200 => ['description' => 'OK', 'schema' => ['type' => 'object', 'properties' => ['data' => ['type' => 'array', 'items' => $ref]]]]]),
            new Operation('GET', '/print-requests/{id}', 'getPrintRequest', 'One of your print requests', ['Printing'], 'printing:read', responses: $one),
            new Operation('POST', '/print-requests', 'createPrintRequest', 'Order a printed document and start paying for it', ['Printing'], 'printing:write', requestSchema: $order, responses: $started),
            new Operation('POST', '/print-requests/{id}/pay', 'payPrintRequest', 'Retry the payment of an unpaid print request', ['Printing'], 'printing:write', requestSchema: $pay, responses: $started),
            new Operation('POST', '/print-requests/{id}/cancel', 'cancelPrintRequest', 'Cancel an unpaid print request', ['Printing'], 'printing:write', responses: $one + [409 => ['description' => 'Already paid']]),
            new Operation('GET', '/admin/fees', 'adminGetFees', 'Staff: tier fees and printing prices', ['Fees admin'], 'fees:read'),
            new Operation('PUT', '/admin/fees/tiers/{slug}', 'adminSaveTierFees', 'Staff: set a tier registration fee and membership fee (dues schedule)', ['Fees admin'], 'fees:write',
                requestSchema: ['type' => 'object', 'required' => ['registration_fee_minor'], 'properties' => [
                    'registration_fee_minor' => ['type' => 'integer'], 'membership_fee_minor' => ['type' => 'integer'], 'year' => ['type' => 'integer'],
                ]]),
            new Operation('PUT', '/admin/fees/prices/{code}', 'adminSaveFeePrice', 'Staff: set a printing price', ['Fees admin'], 'fees:write',
                requestSchema: ['type' => 'object', 'required' => ['amount_minor'], 'properties' => ['amount_minor' => ['type' => 'integer']]]),
            new Operation('GET', '/admin/print-requests', 'adminListPrintRequests', 'Staff: print fulfilment queue', ['Fees admin'], 'printing:read', paginated: true),
            new Operation('POST', '/admin/print-requests/{id}/status', 'adminAdvancePrintRequest', 'Staff: move a print request (printing, ready, collected, delivered, cancelled)', ['Fees admin'], 'printing:write',
                requestSchema: ['type' => 'object', 'required' => ['status'], 'properties' => ['status' => ['type' => 'string', 'enum' => PrintRequestStatus::ADMIN_TARGETS], 'note' => ['type' => 'string']]],
                responses: $one + [409 => ['description' => 'Transition not allowed']]),
        ];
    }
}

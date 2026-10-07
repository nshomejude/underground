<?php

declare(strict_types=1);

namespace Interfaces\Http\Api\V1\Petitions;

use Shared\Api\OpenApi\Operation;

/** The OpenAPI operations contributed by the Petitions context. */
final class OpenApiOperations
{
    /** @return list<Operation> */
    public static function all(): array
    {
        $str = ['type' => 'string'];
        $pdf = [200 => ['description' => 'The certificate PDF (application/pdf); X-Content-SHA256 carries its hash']];
        $petition = ['$ref' => '#/components/schemas/Petition'];

        return [
            new Operation('GET', '/petitions', 'listPetitions', 'Petitions open, closed or delivered (or your own with mine=1)', ['Petitions'], 'petitions:read', paginated: true, parameters: [
                ['name' => 'status', 'in' => 'query', 'schema' => ['type' => 'string', 'enum' => ['draft', 'open', 'rejected', 'closed', 'delivered']]],
                ['name' => 'mine', 'in' => 'query', 'schema' => ['type' => 'boolean']],
                ['name' => 'q', 'in' => 'query', 'schema' => $str],
            ]),
            new Operation('GET', '/petitions/{id}', 'getPetition', 'One petition with your signing state', ['Petitions'], 'petitions:read', responses: [200 => ['description' => 'OK', 'schema' => ['type' => 'object', 'properties' => ['data' => $petition]]]]),
            new Operation('POST', '/petitions', 'createPetition', 'Submit a petition for moderation', ['Petitions'], 'petitions:write', requestSchema: [
                'type' => 'object', 'required' => ['title', 'summary', 'demands', 'target_authority', 'signature_goal', 'closes_at'],
                'properties' => [
                    'title' => $str, 'summary' => $str, 'demands' => $str, 'target_authority' => $str, 'category' => $str,
                    'signature_goal' => ['type' => 'integer', 'minimum' => 1], 'closes_at' => ['type' => 'string', 'format' => 'date-time'],
                ],
            ], responses: [201 => ['description' => 'Created']]),
            new Operation('POST', '/petitions/{id}/signatures', 'signPetition', 'Sign an open petition (once per member)', ['Petitions'], 'petitions:write', requestSchema: [
                'type' => 'object', 'properties' => ['signer_role' => $str, 'comment' => $str],
            ], responses: [201 => ['description' => 'Signed'], 409 => ['description' => 'Already signed or not open']]),
            new Operation('DELETE', '/petitions/{id}/signatures', 'withdrawSignature', 'Withdraw your signature while the petition is open', ['Petitions'], 'petitions:write', responses: [204 => ['description' => 'Withdrawn']]),
            new Operation('GET', '/petitions/{id}/certificate', 'downloadPetitionCertificate', 'Record certificate PDF of a successful petition (author and signers)', ['Petitions'], 'petitions:read', responses: $pdf),
            new Operation('GET', '/petitions/{id}/participation-certificate', 'downloadParticipationCertificate', 'Your participation certificate PDF for a successful petition you signed', ['Petitions'], 'petitions:read', responses: $pdf),
        ];
    }

    /** @return array<string, mixed> */
    public static function petitionSchema(): array
    {
        $str = ['type' => 'string'];
        $date = ['type' => ['string', 'null'], 'format' => 'date-time'];

        return [
            'type' => 'object',
            'properties' => [
                'id' => ['type' => 'integer'], 'slug' => $str, 'title' => $str, 'summary' => $str, 'demands' => $str,
                'target_authority' => $str, 'category' => ['type' => ['string', 'null']],
                'status' => ['type' => 'string', 'enum' => ['draft', 'open', 'rejected', 'closed', 'delivered']],
                'outcome' => ['type' => ['string', 'null'], 'enum' => ['succeeded', 'failed', null]],
                'signature_goal' => ['type' => 'integer'], 'signatures' => ['type' => 'integer'],
                'closes_at' => ['type' => 'string', 'format' => 'date-time'], 'opened_at' => $date, 'closed_at' => $date, 'delivered_at' => $date,
                'viewer' => ['type' => 'object'],
                'certificate' => ['type' => ['object', 'null']],
            ],
        ];
    }
}

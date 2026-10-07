<?php

declare(strict_types=1);

namespace Interfaces\Http\Projects;

use Shared\Api\OpenApi\Operation;

/** OpenAPI operations of the Projects transparency API. */
final class OpenApiOperations
{
    /** @return list<Operation> */
    public static function all(): array
    {
        $tags = ['Projects'];
        $obj = ['type' => 'object', 'properties' => ['data' => ['type' => 'object']]];
        $list = ['type' => 'object', 'properties' => [
            'data' => ['type' => 'array', 'items' => ['type' => 'object']],
            'meta' => ['type' => 'object'],
        ]];
        $ok = fn (array $schema): array => [200 => ['description' => 'OK', 'schema' => $schema], 404 => ['description' => 'Not found or not public']];
        $created = [201 => ['description' => 'Created', 'schema' => $obj], 404 => ['description' => 'Not found']];
        $read = 'projects:read';
        $write = 'projects:write';

        return [
            new Operation('GET', '/projects', 'listProjects', 'List public projects with funding progress', $tags, $read, responses: [200 => ['description' => 'OK', 'schema' => $list]], paginated: true),
            new Operation('GET', '/projects/{project}', 'getProject', 'Project transparency: goal, raised, remaining, spent, KPIs, beneficiaries, milestones', $tags, $read, responses: $ok($obj)),
            new Operation('GET', '/projects/{project}/updates', 'listProjectUpdates', 'Published updates and reports with attachments', $tags, $read, responses: $ok($list), paginated: true),
            new Operation('GET', '/projects/{project}/contributions', 'listProjectContributions', 'Confirmed contributions (anonymity honoured)', $tags, $read, responses: $ok($list), paginated: true),
            new Operation('GET', '/projects/{project}/expenses', 'listProjectExpenses', 'Recorded expenses: how the money was spent', $tags, $read, responses: $ok($list), paginated: true),
            new Operation('GET', '/projects/{project}/beneficiaries', 'getProjectBeneficiaries', 'Beneficiaries planned vs actual; consenting named companies', $tags, $read, responses: $ok($obj)),
            new Operation('POST', '/projects/{id}/contributions', 'contributeToProject', 'Contribute: starts a mobile-money payment', $tags, 'projects:contribute',
                requestSchema: ['type' => 'object', 'required' => ['amount_minor', 'msisdn'], 'properties' => [
                    'amount_minor' => ['type' => 'integer', 'description' => 'XAF (no minor unit)'],
                    'msisdn' => ['type' => 'string'],
                    'channel' => ['type' => 'string', 'enum' => ['mtn_momo', 'orange_money']],
                    'anonymous' => ['type' => 'boolean', 'default' => true],
                    'display_name' => ['type' => 'string'],
                ]],
                responses: [202 => ['description' => 'Payment started', 'schema' => $obj], 404 => ['description' => 'Not found'], 409 => ['description' => 'Not accepting contributions']]),
            new Operation('PATCH', '/projects/{id}/funding', 'updateProjectFunding', 'Set funding goal, dates, region, visibility (admin)', $tags, $write,
                requestSchema: ['type' => 'object'], responses: $ok($obj)),
            new Operation('POST', '/projects/{id}/status', 'changeProjectStatus', 'Move the project through its lifecycle (admin)', $tags, $write,
                requestSchema: ['type' => 'object', 'required' => ['status'], 'properties' => ['status' => ['type' => 'string', 'enum' => ['draft', 'fundraising', 'funded', 'in_progress', 'completed', 'cancelled']]]],
                responses: $ok($obj) + [409 => ['description' => 'Transition not allowed']]),
            new Operation('POST', '/projects/{id}/updates', 'publishProjectUpdate', 'Publish an update/report (admin; multipart for attachments)', $tags, $write, requestSchema: ['type' => 'object'], responses: $created),
            new Operation('POST', '/projects/{id}/expenses', 'recordProjectExpense', 'Record an expense (finance admin; multipart for the receipt)', $tags, $write, requestSchema: ['type' => 'object'], responses: $created),
            new Operation('POST', '/projects/{id}/kpis', 'defineProjectKpi', 'Define a KPI (admin)', $tags, $write, requestSchema: ['type' => 'object'], responses: $created),
            new Operation('POST', '/projects/{id}/kpis/{kpi}/readings', 'recordProjectKpiReading', 'Record a KPI reading (admin)', $tags, $write, requestSchema: ['type' => 'object'], responses: $created),
            new Operation('PUT', '/projects/{id}/beneficiaries', 'recordProjectBeneficiaries', 'Record beneficiaries planned vs actual for a category (admin)', $tags, $write, requestSchema: ['type' => 'object'], responses: $ok($obj)),
        ];
    }
}

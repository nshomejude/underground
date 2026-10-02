<?php

declare(strict_types=1);

namespace Shared\Api\OpenApi;

/** Registers the existing public /api/v1 endpoints (no API key required). */
final class PublicEndpoints
{
    public static function register(Registry $registry): void
    {
        $data = ['type' => 'object', 'properties' => ['data' => ['type' => 'object']]];
        $list = ['type' => 'object', 'properties' => ['data' => ['type' => 'array', 'items' => ['type' => 'object']]]];
        $ok = fn (array $schema): array => [200 => ['description' => 'OK', 'schema' => $schema]];

        $registry->add(
            new Operation('GET', '/', 'apiIndex', 'API version handshake', ['Meta'], responses: $ok($data)),
            new Operation('GET', '/capabilities', 'listCapabilities', 'List capabilities', ['Content'], responses: $ok($list)),
            new Operation('GET', '/capabilities/{slug}', 'getCapability', 'Get a capability', ['Content'], responses: $ok($data) + [404 => ['description' => 'Not found']]),
            new Operation('GET', '/sectors', 'listSectors', 'List sectors', ['Content'], responses: $ok($list)),
            new Operation('GET', '/sectors/{slug}', 'getSector', 'Get a sector', ['Content'], responses: $ok($data) + [404 => ['description' => 'Not found']]),
            new Operation('GET', '/metrics', 'listMetrics', 'List headline metrics', ['Content'], responses: $ok($list)),
            new Operation('GET', '/engagement-models', 'listEngagementModels', 'List engagement models', ['Content'], responses: $ok($list)),
            new Operation('GET', '/pillars', 'listPillars', 'List pillars', ['Content'], responses: $ok($list)),
            new Operation('GET', '/insights', 'listInsights', 'List insights', ['Insights'], responses: $ok($list)),
            new Operation('GET', '/insights/{slug}', 'getInsight', 'Get an insight', ['Insights'], responses: $ok($data) + [404 => ['description' => 'Not found']]),
            new Operation('POST', '/inquiries', 'submitInquiry', 'Submit an inquiry', ['Engagement'],
                requestSchema: ['type' => 'object'], responses: [201 => ['description' => 'Created', 'schema' => $data]]),
            new Operation('GET', '/inquiries/{reference}', 'getInquiry', 'Track an inquiry by reference', ['Engagement'], responses: $ok($data) + [404 => ['description' => 'Not found']]),
            new Operation('GET', '/membership/tiers', 'listMembershipTiers', 'List membership tiers', ['Membership'], responses: $ok($list)),
            new Operation('POST', '/membership/applications', 'applyForMembership', 'Apply for membership', ['Membership'],
                requestSchema: ['type' => 'object'], responses: [201 => ['description' => 'Created', 'schema' => $data]]),
            new Operation('GET', '/membership/applications/{reference}', 'getMembershipApplication', 'Track a membership application', ['Membership'], responses: $ok($data) + [404 => ['description' => 'Not found']]),
            new Operation('GET', '/openapi.json', 'getOpenApiDocument', 'This OpenAPI 3.1 document', ['Meta']),
        );
    }
}

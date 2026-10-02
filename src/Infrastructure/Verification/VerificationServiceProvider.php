<?php

declare(strict_types=1);

namespace Infrastructure\Verification;

use Domain\Verification\Repositories\DocumentVault;
use Domain\Verification\Repositories\MemberNotifier;
use Domain\Verification\Repositories\SubmissionRepository;
use Illuminate\Support\ServiceProvider;
use Shared\Api\OpenApi\Registry;

final class VerificationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(SubmissionRepository::class, EloquentSubmissionRepository::class);
        $this->app->bind(DocumentVault::class, DiskDocumentVault::class);
        $this->app->bind(MemberNotifier::class, NotificationMemberNotifier::class);
    }

    public function boot(): void
    {
        $this->registerOpenApi();
    }

    /** Document the (single) Verification API operation. Signature used: Registry::operation($method, $path, array $operation). */
    private function registerOpenApi(): void
    {
        $status = ['type' => 'object', 'properties' => [
            'status' => ['type' => 'string', 'enum' => ['none', 'draft', 'submitted', 'in_review', 'approved', 'rejected', 'expired']],
            'verified' => ['type' => 'boolean'],
            'expires_at' => ['type' => ['string', 'null'], 'format' => 'date-time'],
        ]];

        $this->app->make(Registry::class)->operation('get', '/verification/status', [
            'operationId' => 'getVerificationStatus',
            'summary' => 'Your identity and company verification status',
            'description' => 'Read-only. Documents are submitted in the member area and reviewed manually; they cannot be uploaded through the API.',
            'tags' => ['Verification'],
            'security' => [['apiKey' => ['verification:read']]],
            'x-required-scope' => 'verification:read',
            'responses' => [
                '200' => ['description' => 'Verification status', 'content' => ['application/json' => ['schema' => [
                    'type' => 'object',
                    'properties' => ['data' => ['type' => 'object', 'properties' => ['identity' => $status, 'company' => $status]]],
                ]]]],
                '401' => ['description' => 'Missing or invalid API key'],
                '403' => ['description' => 'Key lacks the verification:read scope'],
                '429' => ['description' => 'Rate limit or monthly quota exceeded'],
            ],
        ]);
    }
}

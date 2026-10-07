<?php

declare(strict_types=1);

namespace Infrastructure\Payments\MtnMomo;

use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Ramsey\Uuid\Uuid;

/**
 * MTN MoMo SANDBOX only: creates an API user and API key via the provisioning API
 * (POST /v1_0/apiuser, POST /v1_0/apiuser/{id}/apikey) and prints the .env lines.
 * Production credentials come from the MTN Cameroon partner portal, never from this command.
 */
final class MtnSandboxProvisionCommand extends Command
{
    protected $signature = 'payments:mtn-sandbox-provision {--callback-host= : providerCallbackHost (defaults to payments.mtn_momo.callback_host)}';

    protected $description = 'Provision an MTN MoMo sandbox API user + API key (sandbox only)';

    public function handle(): int
    {
        $config = (array) config('payments.mtn_momo', []);
        if (($config['target_environment'] ?? '') !== 'sandbox') {
            $this->error('Refusing: MTN_MOMO_TARGET_ENVIRONMENT is not "sandbox".');

            return self::FAILURE;
        }
        $subscriptionKey = (string) ($config['subscription_key'] ?? '');
        if ($subscriptionKey === '') {
            $this->error('Set MTN_MOMO_SUBSCRIPTION_KEY (Collections primary key from momodeveloper.mtn.com) first.');

            return self::FAILURE;
        }

        $base = rtrim((string) $config['base_url'], '/');
        $userId = Uuid::uuid4()->toString();
        $http = fn () => Http::acceptJson()
            ->timeout((int) ($config['timeout'] ?? 20))
            ->connectTimeout((int) ($config['connect_timeout'] ?? 5))
            ->withHeaders(['Ocp-Apim-Subscription-Key' => $subscriptionKey]);

        try {
            $created = $http()->withHeaders(['X-Reference-Id' => $userId])->post($base.'/v1_0/apiuser', [
                'providerCallbackHost' => (string) ($this->option('callback-host') ?: ($config['callback_host'] ?? 'localhost')),
            ]);
            if ($created->status() !== 201) {
                $this->error("Creating the API user failed (HTTP {$created->status()}).");

                return self::FAILURE;
            }

            $key = $http()->post($base.'/v1_0/apiuser/'.$userId.'/apikey');
            $apiKey = $key->json('apiKey');
            if ($key->status() !== 201 || ! is_string($apiKey) || $apiKey === '') {
                $this->error("Creating the API key failed (HTTP {$key->status()}).");

                return self::FAILURE;
            }
        } catch (ConnectionException) {
            $this->error('MTN sandbox unreachable.');

            return self::FAILURE;
        }

        $this->info('Sandbox API user created. Add to .env (sandbox secrets, do not commit):');
        $this->line('MTN_MOMO_API_USER='.$userId);
        $this->line('MTN_MOMO_API_KEY='.$apiKey);

        return self::SUCCESS;
    }
}

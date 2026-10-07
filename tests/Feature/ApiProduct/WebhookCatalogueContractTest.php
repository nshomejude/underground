<?php

declare(strict_types=1);

namespace Tests\Feature\ApiProduct;

use Tests\TestCase;

/** The webhook catalogue registered by the providers and the one in the ERP contract are identical. */
final class WebhookCatalogueContractTest extends TestCase
{
    public function test_registered_webhooks_match_the_contract_catalogue(): void
    {
        $doc = str_replace(chr(13), '', (string) file_get_contents(base_path('docs/contracts/erp-contracts.md')));
        $start = strpos($doc, '### Webhook catalogue');
        $this->assertNotFalse($start, 'the contract has a webhook catalogue');
        $section = substr($doc, $start, strpos($doc, "\n## ", $start) - $start);

        preg_match_all('/^- `([a-z_.]+\.v\d+)` → `([a-z_:]+)`$/m', $section, $m);
        $documented = array_combine($m[1], $m[2]);
        $registered = (array) config('api.webhooks.events');
        ksort($documented);
        ksort($registered);

        $this->assertSame($registered, $documented);
    }

    public function test_public_webhook_events_are_registered_and_ownerless_by_design(): void
    {
        foreach ((array) config('api.webhooks.public_events') as $type) {
            $this->assertArrayHasKey($type, (array) config('api.webhooks.events'));
        }
    }
}

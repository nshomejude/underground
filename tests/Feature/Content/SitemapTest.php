<?php

declare(strict_types=1);

namespace Tests\Feature\Content;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Infrastructure\Persistence\Eloquent\Models\SectorRecord;
use Tests\TestCase;

final class SitemapTest extends TestCase
{
    use RefreshDatabase;

    public function test_sitemap_is_valid_xml_listing_the_home_page(): void
    {
        $response = $this->get(route('sitemap'));

        $response->assertOk();
        $this->assertStringStartsWith('application/xml', (string) $response->headers->get('Content-Type'));

        $xml = simplexml_load_string($response->getContent());
        $this->assertNotFalse($xml, 'sitemap parses as XML');
        $this->assertSame('urlset', $xml->getName());
        $this->assertStringContainsString('<loc>'.route('home').'</loc>', $response->getContent());
    }

    public function test_sitemap_includes_dynamic_sector_pages(): void
    {
        SectorRecord::factory()->create(['slug' => 'oil-gas']);

        $this->get(route('sitemap'))->assertOk()->assertSee(route('sectors.show', 'oil-gas'), false);
    }
}

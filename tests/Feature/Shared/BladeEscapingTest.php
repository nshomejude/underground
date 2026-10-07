<?php

declare(strict_types=1);

namespace Tests\Feature\Shared;

use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

/** Components that emit raw HTML must not let content break out of it. */
final class BladeEscapingTest extends TestCase
{
    public function test_faq_json_ld_cannot_close_its_script_tag(): void
    {
        $html = Blade::render('<x-faq :items="$items" />', [
            'items' => [['q' => 'Q?', 'a' => '</script><script>alert(1)</script>']],
        ]);

        $this->assertStringNotContainsString('</script><script>', $html);
        $this->assertStringNotContainsString('<script>alert(1)', $html);
    }

    public function test_icon_renders_only_known_names(): void
    {
        $html = Blade::render('<x-icon :name="$name" />', ['name' => '<script>alert(1)</script>']);

        $this->assertStringNotContainsString('<script>', $html);
    }
}

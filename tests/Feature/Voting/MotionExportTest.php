<?php

declare(strict_types=1);

namespace Tests\Feature\Voting;

use App\Models\Motion;
use App\Models\User;
use Application\Governance\Queries\ExportMotions;
use Application\Governance\Queries\ExportMotionsHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\LazyCollection;
use Tests\TestCase;

final class MotionExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_export_streams_every_motion_lazily(): void
    {
        Motion::factory()->count(30)->create();

        $motions = $this->app->make(ExportMotionsHandler::class)(new ExportMotions([]));

        $this->assertInstanceOf(LazyCollection::class, $motions);
        $this->assertCount(30, $motions->all());
        $this->assertSame(Motion::query()->orderBy('id')->pluck('id')->all(), $motions->pluck('id')->all());
    }

    public function test_export_csv_has_a_row_per_motion(): void
    {
        Motion::factory()->count(30)->create();
        $admin = User::factory()->create(['is_admin' => true]);

        $csv = $this->actingAs($admin)->get(route('admin.motions.export'))->assertOk()->streamedContent();

        $this->assertCount(31, array_filter(explode("\n", trim($csv))));
    }
}

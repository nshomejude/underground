<?php

declare(strict_types=1);

namespace Tests\Feature\Network;

use App\Models\Connection;
use App\Models\User;
use Application\Network\Queries\GetMemberProfile;
use Application\Network\Queries\GetMemberProfileHandler;
use Application\Network\Queries\ListMyConnections;
use Application\Network\Queries\ListMyConnectionsHandler;

final class ConnectionsPaginationTest extends NetworkTestCase
{
    public function test_member_profile_counts_connections_in_sql_and_shows_a_capped_mutual_first_strip(): void
    {
        $viewer = $this->listed('Viewer');
        $member = $this->listed('Member');
        foreach (range(1, 14) as $i) {
            $other = $this->listed(sprintf('Contact %02d', $i));
            Connection::factory()->between($member, $other)->accepted()->create();
            if ($i > 12) {
                Connection::factory()->between($viewer, $other)->accepted()->create();
            }
        }

        $page = $this->app->make(GetMemberProfileHandler::class)(new GetMemberProfile($viewer->id, $member->profile->slug));

        $this->assertSame(14, $page->connectionCount);
        $this->assertSame(2, $page->mutualCount);
        $this->assertCount(12, $page->connections);
        $this->assertSame(['Contact 13', 'Contact 14'], $page->connections->take(2)->pluck('display_name')->all());
        $this->assertCount(2, $page->mutualIds);
    }

    public function test_accepted_connections_are_paginated_and_counted(): void
    {
        $viewer = User::factory()->create();
        foreach (User::factory()->count(30)->create() as $other) {
            Connection::factory()->between($viewer, $other)->accepted()->create();
        }
        Connection::factory()->between(User::factory()->create(), $viewer)->create();

        $handler = $this->app->make(ListMyConnectionsHandler::class);

        $first = $handler(new ListMyConnections($viewer->id, 'connections', 1));
        $second = $handler(new ListMyConnections($viewer->id, 'connections', 2));

        $this->assertCount(25, $first->rows->items());
        $this->assertCount(5, $second->rows->items());
        $this->assertSame(['connections' => 30, 'received' => 1, 'sent' => 0, 'blocked' => 0], $first->counts);
    }

    public function test_hub_page_renders_page_two(): void
    {
        $viewer = $this->member('Viewer');
        foreach (User::factory()->count(30)->create() as $other) {
            Connection::factory()->between($viewer, $other)->accepted()->create();
        }

        $this->actingAs($viewer)->get(route('network.connections', ['page' => 2]))
            ->assertOk()->assertSee('nw-count-pill', false)->assertSee('>30<', false);
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Network;

final class DirectorySearchTest extends NetworkTestCase
{
    public function test_directory_search_is_case_insensitive_on_every_driver(): void
    {
        $me = $this->listed('Alice');
        $this->listed('Ama Mensah', 'standard-company');
        $this->listed('Bruno', 'standard-company');
        $key = $this->keyFor($me, ['directory:read']);

        foreach (['ama', 'MENSAH', 'aMa MeN'] as $term) {
            $this->getJson('/api/v1/directory?q='.urlencode($term), $key)
                ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Ama Mensah');
        }
    }

    public function test_like_wildcards_in_the_search_term_are_literal(): void
    {
        $me = $this->listed('Alice');
        $this->listed('Ama Mensah', 'standard-company');

        $this->getJson('/api/v1/directory?q='.urlencode('%'), $this->keyFor($me, ['directory:read']))
            ->assertOk()->assertJsonCount(0, 'data');
    }
}

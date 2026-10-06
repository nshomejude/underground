<?php

declare(strict_types=1);

namespace Tests\Feature\Messaging;

use App\Models\Connection;
use App\Models\User;
use Application\Messaging\Queries\ListConversations;
use Application\Messaging\Queries\ListConversationsHandler;

final class ConversationsPaginationTest extends MessagingTestCase
{
    public function test_conversations_are_paginated(): void
    {
        $viewer = User::factory()->create();
        foreach (User::factory()->count(30)->create() as $other) {
            $this->ensureConversation(Connection::factory()->between($viewer, $other)->accepted()->create());
        }

        $handler = $this->app->make(ListConversationsHandler::class);

        $first = $handler(new ListConversations($viewer->id, 1));
        $second = $handler(new ListConversations($viewer->id, 2));

        $this->assertCount(25, $first->items());
        $this->assertCount(5, $second->items());
        $this->assertSame(30, $first->total());
    }
}

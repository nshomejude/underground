<?php

declare(strict_types=1);

namespace Tests\Unit\Shared;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Notifications\Notification;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

final class AllNotificationsQueuedTest extends TestCase
{
    public function test_every_notification_and_mailable_is_queued(): void
    {
        $root = dirname(__DIR__, 3);
        $files = array_merge(
            array_map(fn ($f) => ['App\\Notifications\\', $f], glob($root.'/app/Notifications/*.php') ?: []),
            array_map(fn ($f) => ['App\\Mail\\', $f], glob($root.'/app/Mail/*.php') ?: []),
        );

        $checked = 0;
        foreach ($files as [$namespace, $file]) {
            $class = $namespace.basename($file, '.php');
            $reflection = new ReflectionClass($class);

            if ($reflection->isAbstract()
                || ! ($reflection->isSubclassOf(Notification::class) || $reflection->isSubclassOf(Mailable::class))) {
                continue;
            }

            $this->assertTrue(
                $reflection->implementsInterface(ShouldQueue::class),
                "{$class} must implement ShouldQueue",
            );
            $checked++;
        }

        $this->assertGreaterThan(10, $checked);
    }
}

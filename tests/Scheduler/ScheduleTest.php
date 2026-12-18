<?php

namespace App\Tests\Scheduler;

use App\Command\CleanupStorageCommand;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Scheduler\Attribute\AsCronTask;

final class ScheduleTest extends TestCase
{
    public function testCleanupIsScheduledOnlyInProd(): void
    {
        $attributes = new \ReflectionClass(CleanupStorageCommand::class)->getAttributes(AsCronTask::class);

        $this->assertCount(1, $attributes);
        $task = $attributes[0]->newInstance();
        $this->assertSame('15 3 * * *', $task->expression);
        $this->assertSame('Europe/Paris', $task->timezone);
        $this->assertSame('prod', $task->env);
    }
}

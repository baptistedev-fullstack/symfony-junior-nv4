<?php

namespace App\Tests\Scheduler;

use App\Command\CleanupStorageCommand;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Scheduler\Attribute\AsCronTask;

final class ScheduleTest extends KernelTestCase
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

    /**
     * Ce que le noyau enregistre vraiment, comme debug:scheduler : la tâche en prod, aucune tâche ailleurs.
     */
    #[DataProvider('environments')]
    public function testTaskIsRegisteredOnlyInProd(string $environment, bool $debug, bool $registered): void
    {
        $kernel = static::bootKernel(['environment' => $environment, 'debug' => $debug]);
        $tester = new CommandTester(new Application($kernel)->find('debug:scheduler'));
        $tester->execute([]);

        if ($registered) {
            $this->assertStringContainsString('15 3 * * *', $tester->getDisplay());
            $this->assertStringContainsString('app:storage:cleanup', $tester->getDisplay());
        } else {
            $this->assertStringNotContainsString('app:storage:cleanup', $tester->getDisplay());
        }
    }

    /**
     * @return iterable<string, array{string, bool, bool}>
     */
    public static function environments(): iterable
    {
        yield 'prod' => ['prod', false, true];
        yield 'dev' => ['dev', true, false];
        yield 'test' => ['test', true, false];
    }
}

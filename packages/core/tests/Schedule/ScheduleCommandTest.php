<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Schedule;

use AdzerCMS\Core\Command\ScheduleCommand;
use AdzerCMS\Core\CoreBundle;
use AdzerCMS\Core\Schedule\Schedule;
use AdzerCMS\Core\Tests\Container;
use AdzerCMS\Core\Tests\Schedule\Fixture\Dormant;
use AdzerCMS\Core\Tests\Schedule\Fixture\Fault;
use AdzerCMS\Core\Tests\Schedule\Fixture\Tick;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\StreamOutput;
use Symfony\Component\Filesystem\Filesystem;

final class ScheduleCommandTest extends KernelTestCase
{
    use Container;

    private const GONE = 'adzercms-test:gone';

    /** @return iterable<string, array{bool, list<string>}> */
    public static function runs(): iterable
    {
        yield 'due console runs entered by itself, one not due waits' => [false, [Tick::LINE, Tick::ENTERED]];
        yield 'due console still running from an earlier run is skipped' => [true, []];
    }

    /** @param list<string> $lines */
    #[DataProvider('runs')]
    #[Group('ACMS-CORE-1061')]
    public function testRunStartsDueConsolesNotRunningYetAndLeavesThem(bool $running, array $lines): void
    {
        $schedule = self::getContainer()->getParameter(Schedule::PARAMETER);
        self::assertIsArray($schedule);
        $fixtures = [Dormant::NAME => Dormant::CRON, Tick::NAME => Tick::CRON];
        self::assertSame($fixtures, array_intersect_key($schedule, $fixtures), 'the schedule takes the cron of each scheduled console');

        $locks = self::parameter(CoreBundle::LOCK_DIRECTORY);
        $root = self::parameter('kernel.project_dir');
        $files = new Filesystem();
        $files->mkdir($locks);
        $log = $files->tempnam(sys_get_temp_dir(), 'adzercms-schedule-');
        $earlier = fopen($locks.'/'.ScheduleCommand::LOCK.Tick::NAME, 'ce') ?: self::fail('the lock of the console is not opened');
        self::assertTrue(!$running || flock($earlier, \LOCK_EX));
        $output = fopen($log, 'w') ?: self::fail('the output of the run is not opened');
        putenv('ADZERCMS_ENTRY='.$root);
        try {
            $code = (new ScheduleCommand($fixtures, $root, self::parameter('kernel.environment'), $locks, self::parameter(CoreBundle::SCHEDULE_DIRECTORY)))(new StreamOutput($output));
            self::assertTrue(flock($earlier, \LOCK_EX), 'the console holds its lock until it ends');
        } finally {
            putenv('ADZERCMS_ENTRY');
            fclose($earlier);
            fclose($output);
        }

        self::assertSame(Command::SUCCESS, $code);
        self::assertSame($lines, file($log, \FILE_IGNORE_NEW_LINES | \FILE_SKIP_EMPTY_LINES));
        $files->remove($log);
    }

    #[Group('ACMS-CORE-1231')]
    public function testConsoleRecordsItsExitCodeAndOutcomeOutsideTheScheduleGoes(): void
    {
        $locks = self::parameter(CoreBundle::LOCK_DIRECTORY);
        $root = self::parameter('kernel.project_dir');
        $files = new Filesystem();
        $outcomes = $files->tempnam(sys_get_temp_dir(), 'adzercms-outcomes-');
        $files->remove($outcomes);
        $files->dumpFile($outcomes.'/'.Dormant::NAME, "0\n");
        $files->dumpFile($outcomes.'/'.self::GONE, "1\n");
        $output = fopen('/dev/null', 'w') ?: self::fail('the output of the run is not opened');
        putenv('ADZERCMS_ENTRY='.$root);
        try {
            (new ScheduleCommand([Dormant::NAME => Dormant::CRON, Fault::NAME => Fault::CRON, Tick::NAME => Tick::CRON], $root, self::parameter('kernel.environment'), $locks, $outcomes))(new StreamOutput($output));
            foreach ([Fault::NAME, Tick::NAME] as $name) {
                $lock = fopen($locks.'/'.ScheduleCommand::LOCK.$name, 'ce') ?: self::fail('the lock of the console is not opened');
                self::assertTrue(flock($lock, \LOCK_EX), 'the outcome is written before the lock goes');
                fclose($lock);
            }
        } finally {
            putenv('ADZERCMS_ENTRY');
            fclose($output);
        }

        $recorded = [];
        foreach (scandir($outcomes) ?: [] as $name) {
            if (!str_starts_with($name, '.')) {
                $recorded[$name] = file_get_contents($outcomes.'/'.$name);
            }
        }
        $files->remove($outcomes);
        self::assertSame([Dormant::NAME => "0\n", Fault::NAME => "1\n", Tick::NAME => "0\n"], $recorded);
    }
}

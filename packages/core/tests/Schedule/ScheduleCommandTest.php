<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Schedule;

use AdzerCMS\Core\Command\ScheduleCommand;
use AdzerCMS\Core\CoreBundle;
use AdzerCMS\Core\Schedule\Schedule;
use AdzerCMS\Core\Tests\Container;
use AdzerCMS\Core\Tests\Schedule\Fixture\Dormant;
use AdzerCMS\Core\Tests\Schedule\Fixture\Fault;
use AdzerCMS\Core\Tests\Schedule\Fixture\Killed;
use AdzerCMS\Core\Tests\Schedule\Fixture\Tick;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

final class ScheduleCommandTest extends KernelTestCase
{
    use Container;

    private const GONE = 'adzercms-test:gone';
    private const RUN = __DIR__.'/Fixture/run.php';
    private const WITHOUT_BRANCHES = ['-d', 'disable_functions=pcntl_fork'];
    private const TIMEOUT = 60;

    private string $log;
    private string $outcomes;

    protected function setUp(): void
    {
        $this->log = (new Filesystem())->tempnam(sys_get_temp_dir(), 'adzercms-schedule-');
        $this->outcomes = $this->log.'.outcomes';
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove([$this->log, $this->outcomes]);
        parent::tearDown();
    }

    /** @return iterable<string, array{list<string>, bool, list<string>}> */
    public static function runs(): iterable
    {
        yield 'due console runs entered by itself in a branch of the run, one not due waits' => [[], false, [Tick::LINE, Tick::ENTERED, Tick::ALONE]];
        yield 'due console runs entered by itself in a process without pcntl' => [self::WITHOUT_BRANCHES, false, [Tick::LINE, Tick::ENTERED, Tick::ALONE]];
        yield 'due console still running from an earlier run is skipped' => [[], true, []];
    }

    /**
     * @param list<string> $settings
     * @param list<string> $lines
     */
    #[DataProvider('runs')]
    #[Group('ACMS-CORE-1061')]
    #[Group('ACMS-CORE-1233')]
    #[Group('ACMS-CORE-1234')]
    public function testRunStartsDueConsolesNotRunningYetAndLeavesThem(array $settings, bool $running, array $lines): void
    {
        $schedule = self::getContainer()->getParameter(Schedule::PARAMETER);
        self::assertIsArray($schedule);
        $fixtures = [Dormant::NAME => Dormant::CRON, Tick::NAME => Tick::CRON];
        self::assertSame($fixtures, array_intersect_key($schedule, $fixtures), 'the schedule takes the cron of each scheduled console');

        $earlier = $running ? $this->console(Tick::NAME) : null;
        $this->start($settings, $fixtures);
        fclose($earlier ?? $this->console(Tick::NAME));

        self::assertSame($lines, file($this->log, \FILE_IGNORE_NEW_LINES | \FILE_SKIP_EMPTY_LINES));
    }

    /** @return iterable<string, array{list<string>}> */
    public static function parents(): iterable
    {
        yield 'branches of the run' => [[]];
        yield 'processes without pcntl' => [self::WITHOUT_BRANCHES];
    }

    /** @param list<string> $settings */
    #[DataProvider('parents')]
    #[Group('ACMS-CORE-1231')]
    public function testConsoleRecordsItsExitCodeAndOutcomeOutsideTheScheduleGoes(array $settings): void
    {
        $files = new Filesystem();
        $files->dumpFile($this->outcomes.'/'.Dormant::NAME, "0\n");
        $files->dumpFile($this->outcomes.'/'.self::GONE, "1\n");
        $this->start($settings, [Dormant::NAME => Dormant::CRON, Fault::NAME => Fault::CRON, Killed::NAME => Killed::CRON, Tick::NAME => Tick::CRON]);
        foreach ([Fault::NAME, Killed::NAME, Tick::NAME] as $name) {
            fclose($this->console($name));
        }

        $recorded = [];
        foreach (scandir($this->outcomes) ?: [] as $name) {
            if (!str_starts_with($name, '.')) {
                $recorded[$name] = file_get_contents($this->outcomes.'/'.$name);
            }
        }
        self::assertSame([Dormant::NAME => "0\n", Fault::NAME => "1\n", Killed::NAME => Killed::OUTCOME."\n", Tick::NAME => "0\n"], $recorded);
    }

    /**
     * @param list<string>          $settings
     * @param array<string, string> $schedule
     */
    private function start(array $settings, array $schedule): void
    {
        $root = self::parameter('kernel.project_dir');
        (new Process([\PHP_BINARY, ...$settings, self::RUN, $root, $this->log, $this->outcomes, json_encode($schedule, \JSON_THROW_ON_ERROR)], $root, timeout: self::TIMEOUT))->mustRun();
    }

    /** @return resource */
    private function console(string $name)
    {
        $locks = self::parameter(CoreBundle::LOCK_DIRECTORY);
        (new Filesystem())->mkdir($locks);
        $lock = fopen($locks.'/'.ScheduleCommand::LOCK.$name, 'ce') ?: self::fail('the lock of the console is not opened');
        self::assertTrue(flock($lock, \LOCK_EX), 'the console holds its lock until it ends');

        return $lock;
    }
}

<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Schedule;

use AdzerCMS\Core\Command\ScheduleCommand;
use AdzerCMS\Core\CoreBundle;
use AdzerCMS\Core\Module\Tree;
use AdzerCMS\Core\Schedule\Schedule;
use AdzerCMS\Core\Tests\Container;
use AdzerCMS\Core\Tests\Schedule\Fixture\Abreast;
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
    private const TIMEOUT = 60;
    private const SCHEDULE = [
        Abreast::NAME => ['cron' => Abreast::CRON, 'concurrent' => true],
        Dormant::NAME => ['cron' => Dormant::CRON, 'concurrent' => false],
        Fault::NAME => ['cron' => Fault::CRON, 'concurrent' => false],
        Killed::NAME => ['cron' => Killed::CRON, 'concurrent' => false],
        Tick::NAME => ['cron' => Tick::CRON, 'concurrent' => false],
    ];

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

    /** @return iterable<string, array{string, bool, int<0, 7>|null, list<string>}> */
    public static function runs(): iterable
    {
        yield 'due console runs entered by itself in a branch of the run, one not due waits' => [Tick::NAME, false, null, [Tick::LINE, Tick::ENTERED, Tick::ALONE]];
        yield 'due console runs entered by itself in a process of a run without its own entry' => [Tick::NAME, true, null, [Tick::LINE, Tick::ENTERED, Tick::ALONE]];
        yield 'due console still running from an earlier run is skipped' => [Tick::NAME, false, \LOCK_EX, []];
        yield 'due concurrent console runs beside its process of an earlier run' => [Abreast::NAME, false, \LOCK_SH, [Abreast::LINE]];
    }

    /**
     * @param int<0, 7>|null $running
     * @param list<string>   $lines
     */
    #[DataProvider('runs')]
    #[Group('ACMS-CORE-1061')]
    #[Group('ACMS-CORE-1233')]
    #[Group('ACMS-CORE-1234')]
    #[Group('ACMS-CORE-1366')]
    public function testRunStartsDueConsolesNotRunningYetAndLeavesThem(string $name, bool $covered, ?int $running, array $lines): void
    {
        $schedule = self::getContainer()->getParameter(Schedule::PARAMETER);
        self::assertIsArray($schedule);
        self::assertSame(self::SCHEDULE, array_intersect_key($schedule, self::SCHEDULE), 'the schedule takes the cron and the concurrency of each scheduled console');

        $earlier = null === $running ? null : $this->console($name, $running);
        $this->start($covered, [Dormant::NAME, $name]);
        if (null !== $earlier) {
            fclose($earlier);
        }
        fclose($this->console($name));

        self::assertSame($lines, file($this->log, \FILE_IGNORE_NEW_LINES | \FILE_SKIP_EMPTY_LINES));
    }

    /** @return iterable<string, array{bool}> */
    public static function parents(): iterable
    {
        yield 'branches of the run' => [false];
        yield 'processes of a run without its own entry' => [true];
    }

    #[DataProvider('parents')]
    #[Group('ACMS-CORE-1231')]
    public function testConsoleRecordsItsExitCodeAndOutcomeOutsideTheScheduleGoes(bool $covered): void
    {
        $files = new Filesystem();
        $files->dumpFile($this->outcomes.'/'.Dormant::NAME, "0\n");
        $files->dumpFile($this->outcomes.'/'.self::GONE, "1\n");
        $this->start($covered, [Dormant::NAME, Fault::NAME, Killed::NAME, Tick::NAME]);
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

    /** @param list<string> $names */
    private function start(bool $covered, array $names): void
    {
        $root = self::parameter('kernel.project_dir');
        $schedule = array_intersect_key(self::SCHEDULE, array_flip($names));
        (new Process([\PHP_BINARY, self::RUN, $root, $this->log, $this->outcomes, json_encode($schedule, \JSON_THROW_ON_ERROR)], $root, $covered ? [Tree::COVERED => $root] : null, timeout: self::TIMEOUT))->mustRun();
    }

    /**
     * @param int<0, 7> $hold
     *
     * @return resource
     */
    private function console(string $name, int $hold = \LOCK_EX)
    {
        $locks = self::parameter(CoreBundle::LOCK_DIRECTORY);
        (new Filesystem())->mkdir($locks);
        $lock = fopen($locks.'/'.ScheduleCommand::LOCK.$name, 'ce') ?: self::fail('the lock of the console is not opened');
        self::assertTrue(flock($lock, $hold), 'the console holds its lock until it ends');

        return $lock;
    }
}

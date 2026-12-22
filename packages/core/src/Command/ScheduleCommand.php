<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Command;

use AdzerCMS\Core\CoreBundle;
use AdzerCMS\Core\Kernel;
use AdzerCMS\Core\Module\Tree;
use AdzerCMS\Core\Schedule\Schedule;
use Cron\CronExpression;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Output\StreamOutput;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;

use function Symfony\Component\Clock\now;

#[AsCommand(name: 'adzercms:schedule', description: 'Starts the module consoles due in the minute the run started, each in its own process that outlives the run and records the exit code of the console, skipping a console still running from an earlier run')]
final class ScheduleCommand
{
    public const LOCK = 'schedule.';
    private const LOCK_DESCRIPTOR = 3;
    private const SHELL = '/bin/sh';
    private const OUTCOME = '"$1" "$2" "$3"; printf "%s\n" "$?" > "$4/.$3" && mv -f "$4/.$3" "$4/$3"';
    private const PENDING = '.';
    private const BRANCHING = ['pcntl_fork', 'pcntl_wait', 'posix_kill'];
    private const SIGNALLED = 128;

    /** @param array<string, string> $schedule */
    public function __construct(
        #[Autowire(param: Schedule::PARAMETER)] private readonly array $schedule,
        #[Autowire(service: 'kernel')] private readonly Kernel $kernel,
        private readonly Connection $connection,
        #[Autowire(param: CoreBundle::LOCK_DIRECTORY)] private readonly string $locks,
        #[Autowire(param: CoreBundle::SCHEDULE_DIRECTORY)] private readonly string $outcomes,
    ) {
    }

    public function __invoke(OutputInterface $output): int
    {
        $minute = (new \DateTimeImmutable('@'.self::started()))->setTimezone(new \DateTimeZone(date_default_timezone_get()));
        $files = new Filesystem();
        $files->mkdir([$this->locks, $this->outcomes]);
        $stale = array_diff(scandir($this->outcomes) ?: [], array_keys($this->schedule));
        $files->remove(array_map(fn (string $name): string => $this->outcomes.'/'.$name, array_filter($stale, static fn (string $name): bool => !str_starts_with($name, self::PENDING))));

        $due = [];
        foreach ($this->schedule as $name => $cron) {
            if (!(new CronExpression($cron))->isDue($minute)) {
                continue;
            }
            $lock = fopen($this->locks.'/'.self::LOCK.$name, 'ce') ?: throw new \RuntimeException(\sprintf('lock of %s is not opened', $name));
            if (flock($lock, \LOCK_EX | \LOCK_NB)) {
                $due[$name] = $lock;
            }
        }
        if ([] === $due) {
            return Command::SUCCESS;
        }

        $entry = $GLOBALS[Tree::ENTERED] ?? null;
        if (\is_resource($entry) && array_all(self::BRANCHING, static fn (string $function): bool => \function_exists($function))) {
            $this->branch($due, $entry, $output);
        } else {
            $this->start($due, $output);
        }
        array_map(fclose(...), $due);

        return Command::SUCCESS;
    }

    /** @param array<string, resource> $due */
    private function start(array $due, OutputInterface $output): void
    {
        $root = $this->kernel->getProjectDir();
        $environment = [...array_diff_key(getenv(), [Tree::COVERED => true]), 'APP_ENV' => $this->kernel->getEnvironment()];
        $streams = [['file', '/dev/null', 'r'], self::stream($output), self::stream($output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output)];
        foreach ($due as $name => $lock) {
            proc_open([self::SHELL, '-c', self::OUTCOME, self::SHELL, $root.'/bin/php', $root.'/bin/console', $name, $this->outcomes], [...$streams, self::LOCK_DESCRIPTOR => $lock], $pipes, $root, $environment);
        }
    }

    /**
     * @param array<string, resource> $due
     * @param resource                $entry
     */
    private function branch(array $due, mixed $entry, OutputInterface $output): void
    {
        $this->connection->close();
        $supervisor = pcntl_fork();
        if (-1 === $supervisor) {
            throw new \RuntimeException('process of the scheduled consoles is not forked');
        }
        if (0 !== $supervisor) {
            return;
        }

        $consoles = [];
        foreach (array_keys($due) as $name) {
            $console = pcntl_fork();
            if (0 === $console) {
                array_map(fclose(...), array_diff_key($due, [$name => true]));
                $this->enter($entry);
                $this->console($name, $output);
            }
            if (0 < $console) {
                $consoles[$console] = $name;
            } else {
                $this->record($name, Command::FAILURE, $due[$name]);
                unset($due[$name]);
            }
        }
        fclose($entry);
        while ([] !== $consoles && 0 < $console = pcntl_wait($status)) {
            $this->record($consoles[$console], pcntl_wifsignaled($status) ? self::SIGNALLED + (int) pcntl_wtermsig($status) : (int) pcntl_wexitstatus($status), $due[$consoles[$console]]);
            unset($consoles[$console]);
        }
        posix_kill(posix_getpid(), \SIGKILL);
    }

    /** @param resource $lock */
    private function record(string $name, int $outcome, mixed $lock): void
    {
        file_put_contents($this->outcomes.'/'.self::PENDING.$name, $outcome."\n");
        rename($this->outcomes.'/'.self::PENDING.$name, $this->outcomes.'/'.$name);
        fclose($lock);
    }

    /** @param resource $entry */
    private function enter(mixed $entry): void
    {
        $own = fopen(stream_get_meta_data($entry)['uri'] ?? '', 'ce') ?: throw new \RuntimeException('entry of the instance is not opened');
        flock($own, \LOCK_SH);
        $GLOBALS[Tree::ENTERED] = $own;
        fclose($entry);
    }

    private function console(string $name, OutputInterface $output): never
    {
        @cli_set_process_title($this->kernel->getProjectDir().'/bin/console '.$name);
        $input = new ArrayInput(['command' => $name]);
        $input->setInteractive(false);

        exit((new Application(new ($this->kernel::class)($this->kernel->getEnvironment(), $this->kernel->isDebug())))->run($input, $output));
    }

    /** @return resource */
    private static function stream(OutputInterface $output)
    {
        return $output instanceof StreamOutput ? $output->getStream() : \STDOUT;
    }

    private static function started(): int
    {
        $started = $_SERVER['REQUEST_TIME'] ?? null;

        return \is_int($started) ? $started : now()->getTimestamp();
    }
}

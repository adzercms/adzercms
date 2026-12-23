<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests;

use Doctrine\DBAL\Exception;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

final readonly class Lanes
{
    public const WIDTH = 'ADZERCMS_LANES';

    private const COPY = __DIR__.'/../bin/adzercms-copy';
    private const DIRECTORY = '/var/lanes';
    private const POLL_MICROSECONDS = 20000;

    public int $width;
    private string $directory;

    public function __construct(private string $root)
    {
        $this->width = max(1, (int) ($_SERVER[self::WIDTH] ?? (new Process(['nproc']))->mustRun()->getOutput()));
        $this->directory = $root.self::DIRECTORY;
    }

    /**
     * @template T
     *
     * @param list<T>                           $jobs
     * @param list<string>                      $databases
     * @param \Closure(T, string, int): Process $command
     * @param \Closure(T, bool, string): void   $done
     */
    public function run(array $jobs, array $databases, \Closure $command, \Closure $done): void
    {
        (new Filesystem())->mkdir($this->directory);
        $lock = fopen($this->directory.'/lock', 'ce');
        if (false === $lock || !flock($lock, \LOCK_EX)) {
            throw new \RuntimeException(\sprintf('%s is not locked', $this->directory));
        }

        pcntl_async_signals(true);
        foreach ([\SIGINT, \SIGTERM, \SIGHUP] as $signal) {
            pcntl_signal($signal, static fn (int $signal) => exit(128 + $signal));
        }

        $lanes = $this->prepared(min($this->width, \count($jobs)), $databases);
        $running = [];
        while ([] !== $jobs || [] !== $running) {
            foreach ($lanes as $lane => $directory) {
                if ([] !== $jobs && !isset($running[$lane])) {
                    $job = array_shift($jobs);
                    $process = $command($job, $directory, $lane)->setTimeout(null);
                    $process->start();
                    $running[$lane] = [$job, $process];
                }
            }
            usleep(self::POLL_MICROSECONDS);
            foreach ($running as $lane => [$job, $process]) {
                if (!$process->isRunning()) {
                    unset($running[$lane]);
                    $done($job, $process->isSuccessful(), str_replace($lanes[$lane].'/', $this->root.'/', $process->getOutput().$process->getErrorOutput()));
                }
            }
        }
    }

    /**
     * @param list<string> $databases
     *
     * @return list<string>
     */
    private function prepared(int $count, array $databases): array
    {
        $copies = [];
        for ($lane = 0; $lane < $count; ++$lane) {
            try {
                foreach (0 === $lane ? [] : $databases as $url) {
                    Database::create(Database::parameters(Database::ofLane($url, $lane)));
                }
            } catch (Exception $refusal) {
                fwrite(\STDERR, \sprintf("lanes: %d of %d, the database of the next one is refused: %s\n", $lane, $count, $refusal->getMessage()));
                break;
            }
            $copy = new Process([self::COPY, '--vendor', $this->root, $this->directory.'/'.$lane], $this->root, timeout: null);
            $copy->start();
            $copies[] = $copy;
        }

        $lanes = [];
        foreach ($copies as $lane => $copy) {
            $copy->wait();
            if (!$copy->isSuccessful()) {
                throw new \RuntimeException(\sprintf('lane %d is not copied: %s', $lane, $copy->getErrorOutput()));
            }
            $lanes[] = $this->directory.'/'.$lane;
        }

        return $lanes;
    }
}

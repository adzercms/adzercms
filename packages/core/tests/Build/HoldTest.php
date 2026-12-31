<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Build;

use AdzerCMS\Core\Build\Builds;
use AdzerCMS\Core\Module\Tree;
use Composer\Autoload\ClassLoader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

final class HoldTest extends TestCase
{
    private const ENTRY = <<<'PHP'
        <?php
        require_once dirname(__DIR__).'/config/hold.php';
        echo "entered\n";
        $root = dirname(__DIR__);
        if ('leave' === ($argv[1] ?? null)) {
            $jobs = fopen($root.'/var/lock/refresh', 'c');
            while (flock($jobs, LOCK_SH | LOCK_NB)) {
                flock($jobs, LOCK_UN);
                usleep(10000);
            }
            file_put_contents($root.'/served', file_get_contents($argv[2].'/', false, stream_context_create(['http' => ['ignore_errors' => true, 'timeout' => 10]])));
            touch($root.'/left');
        }
        if ('spawn' === ($argv[1] ?? null)) {
            while (!is_file($root.'/closed')) {
                usleep(10000);
            }
            require $argv[2];
            echo (new Symfony\Component\Process\Process([PHP_BINARY, __FILE__]))->mustRun()->getOutput();
        }
        if ('start' === ($argv[1] ?? null)) {
            proc_open([PHP_BINARY, '-r', 'touch($argv[1]); while (is_file($argv[1])) { usleep(10000); clearstatcache(); }', $root.'/started'], [['file', '/dev/null', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']], $pipes);
            while (!is_file($root.'/started')) {
                usleep(10000);
            }
        }
        PHP;
    private const CODE = <<<'PHP'
        <?php
        require_once dirname(__DIR__).'/config/hold.php';
        echo require dirname(__DIR__).'/code.php';
        PHP;
    private const BUILT = <<<'PHP'
        <?php
        require_once dirname(__DIR__).'/config/hold.php';
        require getenv('AUTOLOAD');
        $held = (new AdzerCMS\Core\Build\Builds(dirname(__DIR__).'/var/build/prod', dirname(__DIR__).'/var/cache/prod'))->hold(null);
        echo require dirname(__DIR__).'/code.php';
        PHP;
    private const STEP = __DIR__.'/Fixture/step';
    private const CORE = '/vendor/adzercms/core';

    private string $root;
    /** @var list<resource> */
    private array $hold = [];
    private ?Process $server = null;

    protected function setUp(): void
    {
        $root = sys_get_temp_dir().'/adzercms-hold-'.bin2hex(random_bytes(4));
        $files = new Filesystem();
        $files->mkdir($root.'/var/lock');
        $this->root = realpath($root) ?: self::fail('the instance root is not made');
        $files->copy(\dirname(__DIR__, 3).'/skeleton/config/hold.php', $this->root.'/config/hold.php');
        $files->symlink(\dirname(__DIR__, 2), $this->root.self::CORE);
        $files->dumpFile($this->root.'/public/index.php', self::ENTRY);
        $files->dumpFile($this->root.'/bin/console', self::ENTRY);
    }

    protected function tearDown(): void
    {
        $this->server?->stop(0);
        $this->open();
        (new Filesystem())->remove($this->root);
    }

    #[Group('ACMS-CORE-0964')]
    #[Group('ACMS-CORE-0966')]
    #[DataProvider('dependencies')]
    public function testClosedEntryAnswersRequestWith503AndHoldsJobUntilOpened(bool $moving): void
    {
        $address = $this->serve();
        $this->close();
        if ($moving) {
            $files = new Filesystem();
            $files->copy($this->root.self::CORE.'/config/hold.php', $this->root.'/var/build/hold.php');
            $files->remove($this->root.'/vendor');
        }

        self::assertSame([503, true, ''], $this->get($address));
        $job = $this->console();
        $job->start();
        usleep(300000);
        self::assertSame([true, ''], [$job->isRunning(), $job->getOutput()], 'a job waits for the end of the hold');

        $this->open();
        $job->wait();

        self::assertSame("entered\n", $job->getOutput());
        self::assertSame([200, false, "entered\n"], $this->get($address));
    }

    /** @return iterable<string, array{bool}> */
    public static function dependencies(): iterable
    {
        yield 'dependencies in place' => [false];
        yield 'dependencies on the move' => [true];
    }

    #[Group('ACMS-CORE-1367')]
    public function testEnteredJobSeesItsEntryClosedUntilOpened(): void
    {
        $tree = new Tree($this->root);
        self::assertFalse($tree->awaited());

        $this->close();
        self::assertTrue($tree->awaited(), 'a job that polls an outer event leaves for the hold');

        $this->open();
        self::assertFalse($tree->awaited(), 'the check itself closes nothing');
    }

    #[Group('ACMS-CORE-0964')]
    #[Group('ACMS-CORE-0965')]
    #[Group('ACMS-CORE-1126')]
    #[Group('ACMS-CORE-1127')]
    #[Group('ACMS-CORE-0967')]
    #[Group('ACMS-CORE-1130')]
    #[Group('ACMS-CORE-1178')]
    #[Group('ACMS-CORE-1179')]
    #[Group('ACMS-CORE-1182')]
    #[Group('ACMS-CORE-1184')]
    #[Group('ACMS-CORE-1221')]
    #[Group('ACMS-CORE-1257')]
    #[Group('ACMS-CORE-1283')]
    #[DataProvider('holders')]
    public function testHolderServesRequestsUntilEnteredJobsLeaveThenCoversItsStepsClosed(bool $job): void
    {
        self::stock($this->root);
        $files = new Filesystem();
        $files->dumpFile($this->root.'/.env.local', '');
        $files->dumpFile($this->root.'/var/composer.installed', hash('sha256', '{}')."\n");
        $files->dumpFile($this->root.'/var/build/prod_set/build', 'before');
        $entered = $this->console('leave', $this->serve());
        $entered->start();
        $entered->waitUntil(static fn (string $type, string $output): bool => str_contains($output, 'entered'));

        if ($job) {
            $copy = $this->root.'/var/stage';
            $files->dumpFile($this->root.'/.gitignore', "/*\n!/notes.txt\n");
            foreach (['pre-commit', 'post-commit'] as $hook) {
                $files->symlink(__DIR__.'/Fixture/hook', $this->root.'/var/hooks/'.$hook);
            }
            foreach ([['init', '--quiet'], ['config', 'user.name', 'Site'], ['config', 'user.email', 'site@acme.test'], ['commit', '--quiet', '--allow-empty', '--message', 'Site'], ['config', 'core.hooksPath', $this->root.'/var/hooks']] as $arguments) {
                (new Process(['git', ...$arguments], $this->root))->mustRun();
            }
            self::assertNull((new Tree($this->root))->refresh('Refresh', [], $copy, static function () use ($copy): array {
                self::stock($copy);

                return [];
            }, fn () => $files->dumpFile($this->root.'/notes.txt', 'noted'), static fn () => self::fail('a done operation returns nothing')));
        } else {
            (new Process([\dirname(__DIR__, 2).'/bin/adzercms-refresh', '--set', 'PROBE=one', '--ahead', 'PROBE=two', '--', 'bin/php', 'bin/console', 'slots'], $this->root))->mustRun();
        }

        $steps = file($this->root.'/steps', \FILE_IGNORE_NEW_LINES) ?: [];
        $covered = preg_grep('/^live (?!adzercms:cache --prune |adzercms:failing |post-commit )/', $steps) ?: [];
        $state = static fn (string $step, int $fields = 4): string => implode(' ', \array_slice(explode(' ', $step), -$fields));
        self::assertSame($job, [] !== preg_grep('/^live pre-commit /', $covered), 'the commit gate of the site judges the operation under the hold');
        self::assertSame($job ? ['live post-commit  left open open'] : [], array_values(preg_grep('/^live post-commit /', $steps) ?: []), 'the hook of the commit runs once after the hold and enters on its own');
        self::assertSame("entered\n", file_get_contents($this->root.'/served'), 'requests are served while the holder awaits an entered job');
        self::assertNotSame([], $covered);
        self::assertSame(!$job, [] !== preg_grep('/^live slots /', $covered), 'the command of the caller runs under the hold');
        self::assertSame([$this->root.' left closed closed'], array_values(array_unique(array_map($state, $covered))), 'steps of the live tree go after the entered process left, covered by the hold, requests and jobs closed');
        self::assertSame([$this->root.' left open open'], array_values(array_map($state, preg_grep('/^live adzercms:cache --prune /', $steps) ?: [])), 'builds without processes go once after the hold');
        self::assertSame(array_fill(0, $job ? 1 : 2, 'running open open'), array_values(array_map(static fn (string $step): string => $state($step, 3), preg_grep('/^live adzercms:failing /', $steps) ?: [])), 'the current build of each set answers for its pages before the hold');
        self::assertCount($job ? 0 : 1, preg_grep('/^copy adzercms:cache --migrate /', $steps) ?: [], 'the set unread by requests switches in the copy');
        self::assertSame(
            ['open open'],
            array_values(array_unique(array_map(static fn (string $step): string => $state($step, 2), preg_grep('/^copy /', $steps) ?: []))),
            'the copy builds while requests are served and jobs enter',
        );
    }

    /** @return iterable<string, array{bool}> */
    public static function holders(): iterable
    {
        yield 'refresh script' => [false];
        yield 'modules job' => [true];
    }

    #[Group('ACMS-CORE-1229')]
    public function testRequestAfterHoldRunsCodeSwappedUnderItPastStaleOpcache(): void
    {
        $files = new Filesystem();
        $copy = $this->root.'/var/stage';
        self::stock($this->root);
        self::stock($copy);
        $files->dumpFile($this->root.'/var/composer.installed', hash('sha256', '{}')."\n");
        $files->dumpFile($this->root.'/public/index.php', self::CODE);
        $files->dumpFile($this->root.'/code.php', "<?php return 'before';\n");
        $address = $this->serve('opcache.enable=1', 'opcache.validate_timestamps=0');
        $started = time();
        self::assertSame([200, false, 'before'], $this->get($address));

        $this->close();
        $files->dumpFile($this->root.'/code.php', "<?php return 'after';\n");
        while (time() <= $started) {
            usleep(10000);
        }
        (new Process([$copy.'/vendor/bin/adzercms-adopt', $copy], $this->root, ['APP_BUILD' => 'build'], timeout: 10))->mustRun();
        $this->open();

        self::assertSame([200, false, 'after'], $this->get($address), 'the first request after the hold runs the swapped code');
        self::assertSame([200, false, 'after'], $this->get($address), 'the reset cache serves the swapped code');
    }

    /** @param list<string> $settings */
    #[Group('ACMS-CORE-1394')]
    #[DataProvider('edits')]
    public function testRequestOnABuildOpensAnEditOfTheCodeOnlyWithARefresh(bool $built, array $settings, string $served): void
    {
        $files = new Filesystem();
        $files->dumpFile($this->root.'/public/index.php', self::BUILT);
        $files->dumpFile($this->root.'/code.php', "<?php return 'before';\n");
        touch($this->root.'/code.php', time() - 60);
        $files->mkdir($this->root.'/file-cache');
        !$built || (new Builds($this->root.'/var/build/prod', $this->root.'/var/cache/prod'))->switchTo('b1');
        $address = $this->serve('opcache.enable=1', 'opcache.validate_timestamps=1', 'opcache.revalidate_freq=0', ...str_replace('%root%', $this->root, $settings));
        self::assertSame([200, false, 'before'], $this->get($address));

        $files->dumpFile($this->root.'/code.php', "<?php return 'after';\n");
        touch($this->root.'/code.php', time() - 30);

        self::assertSame([200, false, $served], $this->get($address));
    }

    /** @return iterable<string, array{bool, list<string>, string}> */
    public static function edits(): iterable
    {
        yield 'build of the pointer' => [true, [], 'before'];
        yield 'cache without a build' => [false, [], 'after'];
        yield 'state of the cache is closed' => [true, ['opcache.restrict_api=/closed'], 'after'];
        yield 'cache in files outlives the reset' => [true, ['opcache.file_cache=%root%/file-cache'], 'after'];
    }

    #[Group('ACMS-CORE-0967')]
    public function testDescendantsOfEnteredProcessAndCoveredConsolePassClosedEntry(): void
    {
        $parent = $this->console('spawn', self::autoload());
        $parent->start();
        $parent->waitUntil(static fn (string $type, string $output): bool => str_contains($output, 'entered'));
        $this->close();
        touch($this->root.'/closed');
        $parent->wait();

        self::assertSame("entered\nentered\n", $parent->getOutput(), 'a child of an entered process enters');
        self::assertSame("entered\n", (new Process([\PHP_BINARY, $this->root.'/bin/console'], env: ['ADZERCMS_ENTRY' => $this->root], timeout: 10))->mustRun()->getOutput());
    }

    #[Group('ACMS-CORE-0965')]
    #[Group('ACMS-CORE-0967')]
    public function testProcessStartedByEnteredProcessHoldsNoEntryOfIt(): void
    {
        $this->console('start')->mustRun();
        $entry = fopen($this->root.'/var/lock/entry', 'ce') ?: self::fail('the entry lock is not opened');
        try {
            self::assertTrue(flock($entry, \LOCK_EX | \LOCK_NB), 'the entry of a process that left is free while a process it started runs');
        } finally {
            fclose($entry);
        }
    }

    private static function stock(string $tree): void
    {
        $files = new Filesystem();
        $files->symlink(self::STEP, $tree.'/bin/php');
        foreach (['adzercms-build', 'adzercms-adopt'] as $script) {
            $files->symlink(\dirname(__DIR__, 2).'/bin/'.$script, $tree.'/vendor/bin/'.$script);
        }
        $files->dumpFile($tree.'/composer.lock', '{}');
    }

    private static function autoload(): string
    {
        return \dirname((string) (new \ReflectionClass(ClassLoader::class))->getFileName(), 2).'/autoload.php';
    }

    private function console(string ...$arguments): Process
    {
        return new Process([\PHP_BINARY, $this->root.'/bin/console', ...$arguments], timeout: 10);
    }

    private function serve(string ...$settings): string
    {
        $this->server = new Process([\PHP_BINARY, ...array_merge(...array_map(static fn (string $setting): array => ['-d', $setting], $settings)), '-S', '127.0.0.1:0', $this->root.'/public/index.php'], $this->root, ['AUTOLOAD' => self::autoload()]);
        $this->server->start();
        $address = '';
        $this->server->waitUntil(static function (string $type, string $output) use (&$address): bool {
            $address = preg_match('~http://127\.0\.0\.1:\d+~', $output, $match) ? $match[0] : '';

            return '' !== $address;
        });

        return $address;
    }

    /** @return array{int, bool, string} */
    private function get(string $address): array
    {
        $body = (string) file_get_contents($address.'/', false, stream_context_create(['http' => ['ignore_errors' => true, 'timeout' => 10]]));
        $headers = http_get_last_response_headers() ?? [];

        return [(int) (explode(' ', $headers[0] ?? '')[1] ?? 0), [] !== preg_grep('/^Retry-After: \d+$/i', $headers), $body];
    }

    private function close(): void
    {
        foreach (['refresh', 'serve'] as $name) {
            $lock = fopen($this->root.'/var/lock/'.$name, 'ce') ?: self::fail('the hold lock is not opened');
            flock($lock, \LOCK_EX);
            $this->hold[] = $lock;
        }
    }

    private function open(): void
    {
        array_map(fclose(...), $this->hold);
        $this->hold = [];
    }
}

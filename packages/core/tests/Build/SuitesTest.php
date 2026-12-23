<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Build;

use AdzerCMS\Core\Tests\Database;
use AdzerCMS\Core\Tests\Lanes;
use AdzerCMS\Core\Tests\ModuleSuite;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

final class SuitesTest extends TestCase
{
    private const SUITES = '<phpunit><testsuites>'
        .'<testsuite name="Large"><directory>modules/*/tests</directory></testsuite>'
        .'<testsuite name="Small"><file>tests/SmallTest.php</file></testsuite>'
        .'</testsuites></phpunit>';
    private const REFUSAL = <<<'OUT'
        PHPUnit 13.0.0 by Sebastian Bergmann and contributors.

        F.                                                                  2 / 2 (100%%)

        There were 2 failures:

        1) Acme\SmallTest::testFirst
        the page is not found
        Failed asserting that false is true.

        %1$s/tests/SmallTest.php:12
        %1$s/vendor/acme/widget/src/Widget.php:7

        2) Acme\SmallTest::testSecond
        the page is not found
        Failed asserting that false is true.

        %1$s/tests/SmallTest.php:12

        FAILURES!
        Tests: 2, Assertions: 2, Failures: 2.
        OUT;

    private string $root;

    /** @var list<string> */
    private array $created = [];

    protected function setUp(): void
    {
        $root = sys_get_temp_dir().'/adzercms-suites-'.bin2hex(random_bytes(4));
        $files = new Filesystem();
        $files->mkdir($root);
        $this->root = realpath($root) ?: self::fail('the root is not made');
        $files->symlink(__DIR__.'/Fixture/phpunit', $this->root.'/bin/phpunit');
        $files->symlink(ModuleSuite::root().'/bin/php', $this->root.'/bin/php');
        $files->symlink(ModuleSuite::root().'/vendor/autoload.php', $this->root.'/vendor/autoload.php');
        $files->dumpFile($this->root.'/.env', '');
        $files->dumpFile($this->root.'/phpunit.dist.xml', self::SUITES);
        $files->dumpFile($this->root.'/modules/shop/tests/CartTest.php', str_repeat("public function test\n", 130));
        $files->dumpFile($this->root.'/modules/till/tests/TillTest.php', str_repeat("public function test\n", 100));
        $files->dumpFile($this->root.'/tests/SmallTest.php', "public function test\n");
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->root);
        foreach ($this->created as $url) {
            Database::drop(Database::parameters($url));
        }
    }

    #[Group('ACMS-TEST-0152')]
    public function testPartsOfSuitesGoSideBySideEachInTreeAndDatabaseOfItsLane(): void
    {
        $url = Database::ofLane((string) $_SERVER['DATABASE_URL'], 98);
        $this->created = [Database::ofLane($url, 1), Database::ofLane($url, 2)];

        $run = $this->pass(3, $url);

        self::assertSame(
            [
                '0 '.$url.' --colors=never --testsuite Large --filter \\\\(CartTest)::',
                '1 '.$this->created[0].' --colors=never --testsuite Large --filter \\\\(TillTest)::',
                '2 '.$this->created[1].' --colors=never --testsuite Small',
            ],
            $this->calls(),
        );
        self::assertSame(['Large: OK (4 tests)', 'Small: OK (2 tests)'], self::sorted($run->getOutput()), $run->getErrorOutput());
        self::assertSame(0, $run->getExitCode());
    }

    #[Group('ACMS-TEST-0162')]
    public function testSuitesGoInOneLaneWhereDatabaseOfNextIsRefused(): void
    {
        $url = 'mysql://nobody@127.0.0.1:1/site?serverVersion=8.4.0';

        $run = $this->pass(3, $url);

        self::assertSame(['0 '.$url], array_values(array_unique(array_map(static fn (string $call): string => implode(' ', \array_slice(explode(' ', $call), 0, 2)), $this->calls()))));
        self::assertStringStartsWith('lanes: 1 of 3, the database of the next one is refused: ', $run->getErrorOutput());
        self::assertSame(0, $run->getExitCode());
    }

    #[Group('ACMS-TEST-0163')]
    #[Group('ACMS-TEST-0164')]
    public function testRefusedSuiteTellsEachCauseOnceWithoutFramesOfDependencies(): void
    {
        (new Filesystem())->dumpFile($this->root.'/refused/Small', \sprintf(self::REFUSAL, $this->root.'/var/lanes/0'));

        $run = $this->pass(1, 'mysql://127.0.0.1/site', 'mysql://127.0.0.1/site mariadb://127.0.0.1/site');

        self::assertSame(1, $run->getExitCode());
        self::assertSame(<<<OUT
            Large mysql: OK (2 tests)
            Large mariadb: OK (2 tests)
            Small mysql: FAILED (2 tests)
            1) Acme\SmallTest::testFirst
            2) Acme\SmallTest::testSecond
            the page is not found
            Failed asserting that false is true.
            {$this->root}/tests/SmallTest.php:12
            Small mariadb: FAILED, same tests

            OUT, $run->getOutput());
    }

    #[Group('ACMS-TEST-0152')]
    public function testStoppedRunLeavesNoSuiteBehind(): void
    {
        (new Filesystem())->dumpFile($this->root.'/endless/Small', '');
        $run = $this->suites(1, '');
        $run->start();
        $suite = $this->root.'/var/lanes/endless';
        for ($wait = 0; $wait < 200 && '' === (string) @file_get_contents($suite); ++$wait) {
            usleep(50000);
        }
        $process = (int) file_get_contents($suite);
        self::assertTrue(posix_kill($process, 0), $run->getErrorOutput());

        $run->signal(\SIGTERM);

        self::assertSame(128 + \SIGTERM, $run->wait());
        self::assertFalse(posix_kill($process, 0), 'the suite goes on without its run');
    }

    private function pass(int $lanes, string $url, false|string $databases = false): Process
    {
        $run = $this->suites($lanes, $url, $databases);
        $run->run();

        return $run;
    }

    private function suites(int $lanes, string $url, false|string $databases = false): Process
    {
        return new Process(
            [__DIR__.'/../../bin/adzercms-suites'],
            $this->root,
            ['PHP_BINARY' => \PHP_BINARY, Lanes::WIDTH => (string) $lanes, 'DATABASE_URL' => $url, Database::LISTED => $databases],
        );
    }

    /** @return list<string> */
    private function calls(): array
    {
        return self::sorted((string) file_get_contents($this->root.'/var/lanes/calls'));
    }

    /** @return list<string> */
    private static function sorted(string $lines): array
    {
        $sorted = explode("\n", rtrim($lines));
        sort($sorted);

        return $sorted;
    }
}

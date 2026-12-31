<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Build;

use AdzerCMS\Core\Module\Tree;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Process\Process;

final class RefreshTest extends TestCase
{
    private const SCRIPTS = __DIR__.'/../../bin/';
    private const FIXTURE = __DIR__.'/Fixture/';
    private const LOCK = '{"packages": []}';
    private const SUITES = '<phpunit><testsuites><testsuite name="Site"/></testsuites></phpunit>';
    private const PATCHED = 'acme/widget';
    private const INSTALLED = '/vendor/installed';
    private const ZONE = 'UTC-14';
    private const RUN = 600;

    private string $base;
    private string $root;

    protected function setUp(): void
    {
        $base = sys_get_temp_dir().'/adzercms-refresh-'.bin2hex(random_bytes(4));
        $files = new Filesystem();
        $files->mkdir([$base.'/.git', $base.'/site/var']);
        $this->base = realpath($base) ?: self::fail('the repository root is not made');
        $this->root = $this->base.'/site';
        $files->symlink(self::FIXTURE.'php', $this->root.'/bin/php');
        foreach (['adzercms-adopt' => self::SCRIPTS, 'adzercms-build' => self::SCRIPTS, 'adzercms-suites' => self::SCRIPTS, 'adzercms-verify' => self::FIXTURE.'verify', 'adzercms-check' => self::FIXTURE.'check'] as $script => $target) {
            $files->symlink(str_ends_with($target, '/') ? $target.$script : $target, $this->root.'/vendor/bin/'.$script);
        }
        $files->dumpFile($this->root.'/phpunit.dist.xml', self::SUITES);
        $files->dumpFile($this->root.'/.env.local', '');
        $files->dumpFile($this->root.'/.env.test.local', '');
        $files->dumpFile($this->root.'/src/Kernel.php', '');
        $files->dumpFile($this->root.'/public/assets/app.js', '');
        $files->dumpFile($this->root.'/composer.lock', self::LOCK);
        $files->dumpFile($this->root.'/var/composer.installed', hash('sha256', '{}')."\n");
        $files->dumpFile($this->root.'/var/build/prod_set/build', 'before');
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->base);
    }

    #[Group('ACMS-CORE-1022')]
    #[Group('ACMS-CORE-1031')]
    #[Group('ACMS-CORE-1176')]
    #[Group('ACMS-CORE-1391')]
    #[DataProvider('checks')]
    public function testChangedLockReachesLiveTreeOnlyAfterCheckOfCopy(?string $refusal): void
    {
        (new Filesystem())->symlink('../../modules/retired', $this->root.'/vendor/acme/retired');

        $calls = $this->refresh($refusal);

        self::assertStringContainsString('install --working-dir='.$this->root.'/var/next --no-interaction --no-progress --no-scripts', $calls[0]);
        self::assertStringEndsWith('dump-autoload --working-dir='.$this->root.'/var/next --no-interaction --no-scripts --optimize', $calls[1]);
        self::assertSame('copy verify '.$this->root.'/var/next', $calls[2], 'the copy is checked by the check script of its own core');
        self::assertSame(
            ['copy bin/console cache:warmup --env=test', 'copy bin/console importmap:install --no-interaction --env=test'],
            \array_slice($calls, 3, 2),
            'the copy warms its cache and takes the importmap packages of the test environment',
        );
        self::assertSame(
            ['./.env.local', './.env.test.local', './bin', './bin/php', './composer.lock', './phpunit.dist.xml', './public', './src', './src/Kernel.php', './vendor', './vendor/acme', './vendor/bin', './vendor/bin/adzercms-adopt', './vendor/bin/adzercms-build', './vendor/bin/adzercms-check', './vendor/bin/adzercms-suites', './vendor/bin/adzercms-verify', './vendor/installed'],
            file($this->root.'/copied', \FILE_IGNORE_NEW_LINES),
            'the copy is the tree with its environment, without its state, built static and the link of a removed module',
        );
        self::assertSame(
            null === $refusal ? ['copy adzercms-suites.php'] : [],
            array_values(preg_replace('#^copy \S+/#', 'copy ', preg_grep('#^copy \S+/adzercms-suites\.php$#', $calls) ?: [])),
            'the suites of the copy run after its static checks',
        );
        self::assertSame(null === $refusal, is_file($this->root.self::INSTALLED), 'the live tree takes the dependencies of the copy only after its check');
        self::assertSame([], null === $refusal ? [] : array_values(preg_grep('/^bin\/console /', $calls) ?: []), 'a refused copy leaves the live tree untouched');
    }

    /** @return iterable<string, array{bool, bool, bool}> */
    public static function owns(): iterable
    {
        yield 'suites of the instance' => [false, true, true];
        yield 'modules of the instance' => [true, false, true];
        yield 'neither' => [false, false, false];
    }

    #[Group('ACMS-CORE-1176')]
    #[DataProvider('owns')]
    public function testCopyIsCheckedOnlyWithModulesOrSuitesOfInstance(bool $modules, bool $suites, bool $checked): void
    {
        $files = new Filesystem();
        if (!$suites) {
            $files->dumpFile($this->root.'/phpunit.dist.xml', '<phpunit/>');
        }
        if ($modules) {
            $files->mkdir($this->root.'/modules/acme');
        }

        $calls = $this->refresh(null);

        self::assertSame($checked, [] !== preg_grep('/^copy bin\/console cache:warmup --env=test$/', $calls), 'a copy without modules and suites of the instance has nothing of its own to check');
        self::assertSame($checked, is_file($this->root.'/copied'));
        self::assertTrue(is_file($this->root.self::INSTALLED), 'the live tree takes the dependencies of the copy either way');
    }

    #[Group('ACMS-CORE-1022')]
    #[DataProvider('checks')]
    public function testCopyReinstallsPackageOfChangedPatchForItsCheck(?string $refusal): void
    {
        $files = new Filesystem();
        $files->dumpFile($this->root.'/patches.lock.json', json_encode(['patches' => [self::PATCHED => [['url' => 'patches/widget.patch']]]], \JSON_THROW_ON_ERROR));
        $files->mkdir($this->root.'/vendor/'.self::PATCHED);
        $files->dumpFile($this->root.'/var/composer.installed', hash('sha256', self::LOCK)."\n");

        $calls = $this->refresh($refusal);

        self::assertSame(
            [$this->root.'/var/next'],
            array_values(array_map(static fn (string $call): string => preg_replace('#.* reinstall --working-dir=(\S+) --no-interaction --no-progress '.preg_quote(self::PATCHED, '#').'$#', '$1', $call) ?? '', preg_grep('/ reinstall /', $calls) ?: [])),
            'only the copy reinstalls the package of the changed patch',
        );
        self::assertSame(null === $refusal, is_file($this->root.self::INSTALLED), 'the live tree takes it with the vendor of the copy after the check');
        self::assertSame(null === $refusal, is_file($this->root.'/var/patches.installed'), 'the live tree marks the patches installed with the vendor');
    }

    #[Group('ACMS-CORE-1130')]
    #[Group('ACMS-CORE-1177')]
    #[Group('ACMS-CORE-1183')]
    #[Group('ACMS-CORE-1184')]
    #[Group('ACMS-CORE-1225')]
    #[Group('ACMS-CORE-1284')]
    #[DataProvider('locks')]
    public function testBuildOfCopyMovesIntoLiveTreeBeforeMigrationsAndSwitch(bool $changed): void
    {
        if (!$changed) {
            (new Filesystem())->dumpFile($this->root.'/var/composer.installed', hash('sha256', self::LOCK)."\n");
        }
        $vendor = fileinode($this->root.'/vendor');

        $calls = $this->refresh(null);
        $build = trim((string) file_get_contents($this->root.'/public/assets/set/manifest.json'));

        self::assertSame(
            ['copy bin/console cache:warmup', 'copy bin/console importmap:install --no-interaction', 'copy bin/console asset-map:compile --no-interaction', 'bin/console adzercms:failing next/var/failing/1', 'bin/console adzercms:cache --migrate --failing=next/var/failing/1', 'bin/console adzercms:cache --prune'],
            array_values(array_filter($calls, static fn (string $call): bool => !str_contains($call, '--env=test') && 1 === preg_match('/^(copy )?bin\/console /', $call))),
            'the copy builds the cache and the static, the live tree migrates and switches on them in one process, then the free builds go',
        );
        self::assertEqualsWithDelta(time(), strtotime(strstr($build, '-', true).' UTC'), self::RUN, 'the build is named by the time of no zone');
        self::assertDirectoryExists($this->root.'/var/build/prod_set/'.$build, 'the build of the copy moves into the builds of the live tree');
        self::assertSame([], array_filter(['cache', 'files', 'lock', 'log', 'share'], fn (string $name): bool => !is_dir($this->root.'/var/'.$name)), 'the directories the web process writes to are in place');
        self::assertFileExists($this->root.'/assets/vendor/library.js', 'the libraries of the copy reach a live tree without its own');
        self::assertSame([$changed, $changed], [is_file($this->root.self::INSTALLED), $vendor !== fileinode($this->root.'/vendor')], 'the vendor of the copy replaces the live one only on a changed lock');
        self::assertSame($changed, is_file($this->root.'/var/build/hold.php'), 'the entries take the hold check of the copy while the vendor is on the move');
        self::assertSame(hash('sha256', self::LOCK)."\n", file_get_contents($this->root.'/var/composer.installed'));
    }

    #[Group('ACMS-CORE-1178')]
    public function testUncheckedRefreshTakesChangedLockWithoutCheckOfCopy(): void
    {
        $calls = $this->refresh(null, '--unchecked');

        self::assertSame([], preg_grep('/^copy verify /', $calls), 'the caller checked the revision at its source');
        self::assertFileExists($this->root.self::INSTALLED);
    }

    #[Group('ACMS-CORE-1395')]
    #[DataProvider('pours')]
    public function testPouredPackagesReachLiveTreeOnlyWithTheirBuild(?string $refused): void
    {
        $files = new Filesystem();
        $files->dumpFile($this->root.'/var/composer.installed', hash('sha256', self::LOCK)."\n");
        $files->dumpFile($this->root.'/vendor/composer/installed.json', '{}');
        $files->dumpFile($this->root.'/vendor/adzercms/widget/src/Retired.php', '');
        $files->dumpFile($this->root.'/vendor/adzercms/other/src/Kept.php', '');
        $files->dumpFile($this->base.'/pour/widget/src/Added.php', '');
        null === $refused || $files->dumpFile($this->root.'/var/refused', $refused);
        $before = $this->contents();

        $refresh = new Process([self::SCRIPTS.'adzercms-refresh', '--pour', $this->base.'/pour'], $this->root, ['PHP_BINARY' => \PHP_BINARY]);
        $refresh->run();

        self::assertSame(null === $refused, $refresh->isSuccessful(), $refresh->getErrorOutput());
        self::assertSame(
            null === $refused ? ['vendor/adzercms/other/src/Kept.php', 'vendor/adzercms/widget/src/Added.php'] : ['vendor/adzercms/other/src/Kept.php', 'vendor/adzercms/widget/src/Retired.php'],
            array_values(preg_grep('#^vendor/adzercms/#', array_keys($this->contents())) ?: []),
        );
        null === $refused || self::assertSame($before, $this->contents(), 'a refused build leaves the live tree untouched');
        self::assertSame(['dump-autoload'], array_values(array_filter(['install', 'dump-autoload', 'verify'], fn (string $step): bool => [] !== preg_grep('/(^|composer |copy )'.$step.' /', $this->calls()))), 'the copy takes the class map of the packages past the installation and the check of a kept lock');
    }

    /** @return iterable<string, array{?string}> */
    public static function pours(): iterable
    {
        yield 'build of the copy' => [null];
        yield 'build refused' => ['copy bin/console cache:warmup'];
    }

    #[Group('ACMS-CORE-1180')]
    #[DataProvider('repositories')]
    public function testRevisionReachesLiveTreeByFastForwardAfterItsCopyIsBuilt(bool $nested): void
    {
        $files = new Filesystem();
        $git = $this->revise($nested ? $this->base : $this->root);
        $revision = $git('rev-parse', 'revision');
        $files->dumpFile($this->root.'/src/Edited.php', 'edited');
        $files->remove($this->root.'/src/Dropped.php');

        $calls = $this->refresh(null, '--revision', 'revision');
        $copied = file($this->root.'/copied', \FILE_IGNORE_NEW_LINES) ?: [];
        $steps = ['copy bin/console asset-map:compile --no-interaction', 'bin/console adzercms:failing next/var/failing/1', 'bin/console adzercms:cache --migrate --failing=next/var/failing/1', 'bin/console adzercms:cache --prune', 'merged '.$this->root];

        self::assertSame(
            [['./src/Added.php'], 'revised', 'edited'],
            [array_values(array_intersect(['./src/Added.php', './src/Removed.php', './src/Dropped.php', './src/Retired'], $copied)), file_get_contents($this->root.'/var/checked/Kernel.php'), file_get_contents($this->root.'/var/checked/Edited.php')],
            'the copy is the live tree after the fast-forward: the revision over the uncommitted edits of the tree',
        );
        self::assertSame($steps, array_values(array_intersect($calls, $steps)), 'the live tree switches after the copy builds and its own build answers for its pages, its merge hook runs once the site is open and sees the refresh done');
        self::assertLessThan(2, \count(preg_grep('/^merged by settings$/', $calls) ?: []), 'the merge itself leaves the hooks of the git settings to the run after the hold');
        self::assertSame([$revision, 'revised'], [$git('rev-parse', 'HEAD'), file_get_contents($this->root.'/src/Kernel.php')]);
    }

    /** @param list<string> $arguments */
    #[Group('ACMS-CORE-1235')]
    #[Group('ACMS-CORE-1236')]
    #[Group('ACMS-CORE-1237')]
    #[DataProvider('failures')]
    public function testFailureUnderHoldReturnsLiveTree(string $failing, array $arguments): void
    {
        $files = new Filesystem();
        foreach (['vendor/before', 'assets/vendor/before.js', 'public/assets/set/manifest.json', 'var/build/prod_set/build', 'var/build/prod.selection', 'var/build/prod.preview'] as $file) {
            $files->dumpFile($this->root.'/'.$file, 'before');
        }
        $files->dumpFile($this->root.'/patches.lock.json', '{"patches": {}}');
        $git = $this->revise($this->root);
        $files->dumpFile($this->root.'/src/Edited.php', 'edited');
        $files->dumpFile($this->root.'/var/refused', $failing);
        $before = [$git('rev-parse', 'HEAD'), $git('status', '--porcelain'), $this->contents()];

        $refresh = new Process([self::SCRIPTS.'adzercms-refresh', ...$arguments], $this->root, ['PHP_BINARY' => \PHP_BINARY]);

        self::assertSame(1, $refresh->run());
        self::assertStringEndsWith("step failed\n", $refresh->getOutput());
        self::assertContains('bin/console adzercms:cache --migrate', array_map(static fn (string $call): string => explode(' --failing=', $call)[0], file($this->root.'/calls', \FILE_IGNORE_NEW_LINES) ?: []));
        self::assertSame($before, [$git('rev-parse', 'HEAD'), $git('status', '--porcelain'), $this->contents()], 'the live tree is as before the hold: dependencies with their marks, builds, selection, preview, static and commit');
        self::assertSame([], glob($this->root.'/var/next*'));
    }

    /** @return iterable<string, array{string, list<string>}> */
    public static function failures(): iterable
    {
        yield 'migration' => ['bin/console adzercms:cache --migrate *', []];
        yield 'migration of a later set' => ['bin/console adzercms:cache --migrate * PROBE=two', ['--set', 'PROBE=one', '--set', 'PROBE=two']];
        yield 'command of the caller' => ['bin/console slots', ['--', 'bin/php', 'bin/console', 'slots']];
        yield 'migration of a revision' => ['bin/console adzercms:cache --migrate *', ['--revision', 'revision']];
    }

    /** @param list<string> $known */
    #[Group('ACMS-CORE-1255')]
    #[DataProvider('currentBuilds')]
    public function testSwitchOfSetTakesFailingRoutesOfItsCurrentBuild(string $unloaded, array $known): void
    {
        (new Filesystem())->dumpFile($this->root.'/var/refused', $unloaded);

        $calls = $this->refresh(null, '--set', 'PROBE=one', '--set', 'PROBE=two');

        self::assertSame($known, array_values(preg_grep('/^known /', $calls) ?: []));
    }

    /** @return iterable<string, array{string, list<string>}> */
    public static function currentBuilds(): iterable
    {
        yield 'builds load' => ['', ['known build current one', 'known build current two']];
        yield 'build of a set does not load' => ['bin/console adzercms:failing * PROBE=one', ['known ', 'known build current two']];
    }

    #[Group('ACMS-CORE-1255')]
    public function testFirstBuildAsksNoPagesOfTheTreeBeforeIt(): void
    {
        (new Filesystem())->remove($this->root.'/var/build');

        $calls = $this->refresh(null);

        self::assertSame([[], ['known ']], [preg_grep('/adzercms:failing /', $calls), array_values(preg_grep('/^known /', $calls) ?: [])]);
    }

    #[Group('ACMS-CORE-1181')]
    #[Group('ACMS-CORE-1182')]
    public function testSetsBuildInOneCopyThenSwitchEachBeforeCommandOfCaller(): void
    {
        $calls = $this->refresh(null, '--set', 'PROBE=one', '--set', 'PROBE=two', '--', 'bin/php', 'bin/console', 'slots');

        $set = static fn (string $probe): array => ['copy bin/console cache:warmup PROBE='.$probe, 'copy bin/console importmap:install --no-interaction PROBE='.$probe, 'copy bin/console asset-map:compile --no-interaction PROBE='.$probe];
        self::assertSame(
            [...$set('one'), ...$set('two'), 'bin/console adzercms:failing next/var/failing/1 PROBE=one', 'bin/console adzercms:failing next/var/failing/2 PROBE=two', 'bin/console adzercms:cache --migrate --failing=next/var/failing/1 PROBE=one', 'bin/console adzercms:cache --migrate --failing=next/var/failing/2 PROBE=two', 'bin/console slots', 'bin/console adzercms:cache --prune'],
            array_values(array_filter($calls, static fn (string $call): bool => !str_contains($call, '--env=test') && 1 === preg_match('/^(copy )?bin\/console /', $call))),
            'each set builds in the one copy, then migrates and switches, and the command of the caller follows',
        );
    }

    /**
     * @param list<string> $arguments
     * @param list<string> $built
     * @param list<string> $asked
     * @param list<string> $switched
     */
    #[Group('ACMS-CORE-1283')]
    #[DataProvider('aheads')]
    public function testSetUnreadByRequestsIsAskedAndSwitchedInCopyOverLiveState(array $arguments, array $built, array $asked, array $switched): void
    {
        $files = new Filesystem();
        $files->dumpFile($this->root.'/var/files/state', 'live');
        $files->dumpFile($this->root.'/var/build/prod.selection', 'before');

        $calls = $this->refresh(null, ...$arguments, ...['--ahead', 'PROBE=two', '--', 'bin/php', 'bin/console', 'slots']);

        self::assertSame(
            [...$built, 'copy bin/console cache:warmup PROBE=two', ...$asked, 'bin/console adzercms:failing next/var/ahead/1/1 PROBE=two', 'copy bin/console adzercms:cache --migrate --failing=next/var/ahead/1/1 PROBE=two', 'known build current two', 'state live', ...$switched, 'bin/console slots', 'bin/console adzercms:cache --prune'],
            array_values(preg_grep('/ --env=test|^copy verify | importmap:| asset-map:| install /', preg_grep('/^(copy )?bin\/console |^known |^state /', $calls) ?: [], \PREG_GREP_INVERT) ?: []),
            'the copy migrates, asks and switches the set over the live state before the live tree takes it',
        );
        $build = trim((string) file_get_contents($this->root.'/public/assets/set/manifest.json'));
        self::assertSame([$build."\n", true, true], [file_get_contents($this->root.'/var/build/prod_set/build'), is_file($this->root.'/var/build/prod_set/'.$build.'.lock'), is_dir($this->root.'/var/build/prod_set/'.$build)], 'the live tree takes the switched build');
        self::assertSame([] === $switched ? 'before' : $build."\n", file_get_contents($this->root.'/var/build/prod.selection'), 'the selection of the instance is of the set its requests read');
        self::assertSame('live', file_get_contents($this->root.'/var/files/state'), 'the state outlives the copy');
    }

    /** @return iterable<string, array{list<string>, list<string>, list<string>, list<string>}> */
    public static function aheads(): iterable
    {
        yield 'beside the set of the instance' => [
            ['--set', 'PROBE=one'],
            ['copy bin/console cache:warmup PROBE=one'],
            ['bin/console adzercms:failing next/var/failing/1 PROBE=one'],
            ['bin/console adzercms:cache --migrate --failing=next/var/failing/1 PROBE=one', 'known build current one', 'state live'],
        ];
        yield 'alone' => [[], [], [], []];
    }

    #[Group('ACMS-CORE-1283')]
    public function testRefusedSetUnreadByRequestsLeavesLiveTreeUntouched(): void
    {
        $files = new Filesystem();
        $files->dumpFile($this->root.'/var/refused', 'copy bin/console adzercms:cache --migrate *');
        $files->dumpFile($this->root.'/var/files/state', 'live');

        $refresh = new Process([self::SCRIPTS.'adzercms-refresh', '--ahead', 'PROBE=two'], $this->root, ['PHP_BINARY' => \PHP_BINARY]);

        self::assertSame(1, $refresh->run());
        self::assertSame([false, false], [is_file($this->root.self::INSTALLED), is_file($this->root.'/var/build/swapped')], 'the instance is not held');
        self::assertSame(['live', []], [file_get_contents($this->root.'/var/files/state'), glob($this->root.'/var/next*')]);
    }

    #[Group('ACMS-CORE-1181')]
    #[Group('ACMS-CORE-1255')]
    public function testOperationBuildsAndSwitchesItsSelectionAsSetPastCheckOfCopy(): void
    {
        $copy = $this->root.'/var/stage';
        $stage = function () use ($copy): array {
            (new Process(['rsync', '-a', '--exclude=/var', $this->root.'/', $copy.'/']))->mustRun();

            return ['PROBE' => 'one'];
        };

        self::assertNull((new Tree($this->root))->refresh('Install module acme/widget', [], $copy, $stage, static fn () => null, static fn () => self::fail('a done operation returns nothing')));

        self::assertSame(
            ['copy bin/console cache:warmup --env=test', 'copy bin/console importmap:install --no-interaction --env=test', 'copy bin/console cache:warmup PROBE=one', 'copy bin/console importmap:install --no-interaction PROBE=one', 'copy bin/console asset-map:compile --no-interaction PROBE=one', 'bin/console adzercms:failing stage/var/failing/1', 'bin/console adzercms:cache --migrate --failing=stage/var/failing/1 PROBE=one', 'bin/console adzercms:cache --prune'],
            array_values(preg_grep('/^(copy )?bin\/console /', $this->calls()) ?: []),
            'the check of the copy takes the selection of the test environment, the pages are asked without the selection of the operation, the build and the switch take it',
        );
        self::assertContains('PROBE=one', file($this->root.'/.env.local', \FILE_IGNORE_NEW_LINES) ?: []);
    }

    #[Group('ACMS-CORE-1273')]
    public function testCopyComposedByOperationIsNotInstalledAgain(): void
    {
        $copy = $this->root.'/var/stage';
        $stage = function () use ($copy): array {
            (new Process(['rsync', '-a', '--exclude=/var', $this->root.'/', $copy.'/']))->mustRun();

            return [];
        };
        $tree = new Tree($this->root);
        $queue = $tree->take();

        self::assertNull($tree->refresh('Update module acme/widget', [], $copy, $stage, static fn () => null, static fn () => self::fail('a done operation returns nothing'), ''));

        fclose($queue);
        self::assertSame([], preg_grep('/ install --working-dir=/', $this->calls()));
        self::assertSame(hash('sha256', self::LOCK)."\n", file_get_contents($this->root.'/var/composer.installed'), 'the live tree takes the dependencies of the copy');
    }

    #[Group('ACMS-CORE-1258')]
    public function testProcessesOfOperationTakeNoEnvironmentOfItsJob(): void
    {
        [$server, $env] = [$_SERVER, $_ENV];
        try {
            foreach (['APP_DEBUG' => '0', 'PROBE' => 'job', 'SYMFONY_DOTENV_VARS' => 'PROBE'] as $name => $value) {
                $_SERVER[$name] = $_ENV[$name] = $value;
            }
            $outcome = (new Tree($this->root, prepare: self::FIXTURE.'environment'))->refresh('Update module acme/widget', [], $this->root.'/var/stage', static fn (): array => [], static fn () => null, static fn () => null);
        } finally {
            [$_SERVER, $_ENV] = [$server, $env];
        }

        self::assertSame('none none', $outcome);
    }

    #[Group('ACMS-CORE-1257')]
    public function testCommitGateOfSiteRefusesOperation(): void
    {
        $files = new Filesystem();
        $git = $this->revise($this->root);
        $files->symlink(self::FIXTURE.'hook', $this->root.'/var/hooks/pre-commit');
        $files->dumpFile($this->root.'/var/refused', 'hook pre-commit');
        $before = $git('rev-parse', 'HEAD');
        $copy = $this->root.'/var/stage';
        $kernel = fn (string $content) => fn () => $files->dumpFile($this->root.'/src/Kernel.php', $content);
        $stage = function () use ($copy): array {
            (new Process(['rsync', '-a', '--exclude=/var', $this->root.'/', $copy.'/']))->mustRun();

            return [];
        };

        self::assertSame('step failed', (new Tree($this->root))->refresh('Update module acme/widget', [], $copy, $stage, $kernel('updated'), $kernel('')));
        self::assertSame([$before, ''], [$git('rev-parse', 'HEAD'), $git('status', '--porcelain')]);
    }

    /** @return iterable<string, array{bool}> */
    public static function repositories(): iterable
    {
        yield 'instance at the top of the repository' => [false];
        yield 'instance in a directory of the repository' => [true];
    }

    /** @return iterable<string, array{?string}> */
    public static function checks(): iterable
    {
        yield 'copy checked' => [null];
        yield 'copy refused' => ['container of the copy fails'];
    }

    /** @return iterable<string, array{bool}> */
    public static function locks(): iterable
    {
        yield 'lock changed' => [true];
        yield 'lock kept' => [false];
    }

    /** @return \Closure(string...): string */
    private function revise(string $top): \Closure
    {
        $files = new Filesystem();
        $files->dumpFile($top.'/.gitignore', "var/\nvendor/\npublic/assets/\ncalls\ncopied\n");
        foreach (['Removed', 'Edited', 'Dropped', 'Retired/Module'] as $class) {
            $files->dumpFile($this->root.'/src/'.$class.'.php', '');
        }
        $files->symlink(self::FIXTURE.'post-merge', $this->root.'/var/hooks/post-merge');
        $git = static fn (string ...$arguments): string => trim((new Process(['git', '-c', 'user.name=Site', '-c', 'user.email=site@acme.test', ...$arguments], $top))->mustRun()->getOutput());
        $git('init', '--quiet');
        $git('config', 'core.hooksPath', $this->root.'/var/hooks');
        $git('config', 'hook.site.event', 'post-merge');
        $git('config', 'hook.site.command', "echo 'merged by settings' >> '".$this->root."/calls' #");
        $git('add', '--all');
        $git('commit', '--quiet', '--message', 'Site');
        $git('checkout', '--quiet', '-b', 'revision');
        $files->dumpFile($this->root.'/src/Kernel.php', 'revised');
        $files->dumpFile($this->root.'/src/Added.php', '');
        $files->remove([$this->root.'/src/Removed.php', $this->root.'/src/Retired']);
        $git('add', '--all');
        $git('commit', '--quiet', '--message', 'Revision');
        $git('checkout', '--quiet', '-');

        return $git;
    }

    /** @return array<string, string> */
    private function contents(): array
    {
        $contents = [];
        foreach ((new Finder())->files()->in($this->root)->ignoreDotFiles(false)->notPath('~^(calls|copied|var/(lock|hooks|checked)/|var/tests\.lock|var/build/(swapped|hold\.php)$)~') as $file) {
            $contents[$file->getRelativePathname()] = $file->getContents();
        }
        ksort($contents);

        return $contents;
    }

    /** @return list<string> */
    private function refresh(?string $refusal, string ...$arguments): array
    {
        if (null !== $refusal) {
            file_put_contents($this->root.'/var/refusal', $refusal);
        }

        $refresh = new Process([self::SCRIPTS.'adzercms-refresh', ...$arguments], $this->root, ['PHP_BINARY' => \PHP_BINARY, 'TZ' => self::ZONE]);
        $refresh->run();

        self::assertSame(null === $refusal, $refresh->isSuccessful(), $refresh->getErrorOutput());
        self::assertStringContainsString($refusal ?? '', $refresh->getOutput());
        self::assertSame([], glob($this->root.'/var/next*'));

        return $this->calls();
    }

    /** @return list<string> */
    private function calls(): array
    {
        return preg_replace('#'.preg_quote($this->root, '#').'/var/(?=(?:next|stage)/)#', '', file($this->root.'/calls', \FILE_IGNORE_NEW_LINES) ?: []);
    }
}

<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Build;

use AdzerCMS\Core\Build\Builds;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

final class BuildsTest extends TestCase
{
    use ClockSensitiveTrait;

    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir().'/adzercms-builds-'.bin2hex(random_bytes(4));
        (new Filesystem())->mkdir($this->root);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove([$this->root, $this->root.'-runtime']);
    }

    #[Group('ACMS-CORE-0045')]
    public function testCacheWithoutBuildPointerStaysFlatAndUntouched(): void
    {
        $builds = $this->builds();
        touch($this->root.'/App_KernelProdContainer.php');
        touch($this->root.'/App_KernelProdContainer.php.lock');

        $running = $builds->hold(null) ?? self::fail('the process holds the flat cache');
        self::assertNull($running->name);
        self::assertSame([], $builds->prune());
        self::assertFileExists($this->root.'/App_KernelProdContainer.php');

        $builds->switchTo('b1');
        self::assertSame([], $builds->prune(), 'the process started before the first build reads the flat cache on');

        $running->release();
        self::assertSame(['App_KernelProdContainer.php'], $builds->prune());
    }

    #[Group('ACMS-CORE-0045')]
    #[Group('ACMS-CORE-0939')]
    #[Group('ACMS-CORE-1224')]
    public function testRunningProcessKeepsItsBuildWhileFreeOnesAreRemoved(): void
    {
        $builds = $this->builds();
        $runtime = $this->root.'-runtime/';
        (new Filesystem())->mkdir([$runtime.'b1', $runtime.'b3']);
        touch($this->root.'/App_KernelProdContainer.php');
        (new Filesystem())->dumpFile($this->root.'/ContainerAbc/getRouterService.php', '<?php');

        $builds->switchTo('b1');
        (new Filesystem())->mkdir($this->root.'/b1');
        $running = $builds->hold(null);
        self::assertSame('b1', $running?->name);

        foreach (['b2', 'b3'] as $older) {
            (new Filesystem())->mkdir($this->root.'/'.$older);
        }
        $job = $this->holding('b2');

        $builds->switchTo('b4');
        (new Filesystem())->mkdir($this->root.'/b4');

        self::assertSame(['App_KernelProdContainer.php', 'ContainerAbc', 'b3'], $builds->prune());
        self::assertDirectoryExists($this->root.'/b1');
        self::assertDirectoryExists($this->root.'/b2');
        self::assertDirectoryExists($this->root.'/b4');
        self::assertSame([true, false], [is_dir($runtime.'b1'), is_dir($runtime.'b3')], 'the runtime cache leaves with its build');

        $job->stop(0);

        self::assertSame(['b2'], $builds->prune());
        self::assertSame('b4', $builds->hold(null)?->name);

        $running->release();

        self::assertSame(['b1'], $builds->prune());
    }

    #[Group('ACMS-CORE-1223')]
    public function testProcessTakesBuildOfPointerWithoutWritingIntoBuilds(): void
    {
        $builds = $this->builds();
        $builds->switchTo('b1');
        $before = scandir($this->root);
        $builds->hold(null)?->release();

        self::assertSame($before, scandir($this->root));

        (new Filesystem())->remove($this->root.'/b1.lock');
        $this->expectExceptionObject(new \RuntimeException('lock of build b1 is not opened'));
        $builds->hold(null);
    }

    #[Group('ACMS-CORE-0939')]
    public function testFormerModuleSetGoesBehindNewestCurrentOneOnceItsBuildsAreFree(): void
    {
        $beside = $this->set('prod_beside', 'b2');
        $live = $this->set('prod_live', 'b2');
        $former = $this->set('prod_former', 'b1');
        $later = $this->set('prod_later', 'b3');
        $preview = $this->set('prod_preview', 'b4');

        self::assertSame([], $beside->retire($live), 'a set of the refresh of the live one stays');
        self::assertSame([], $later->retire($live), 'a set built after the live one stays');
        self::assertSame(['b3'], $later->retire($live, $preview), 'a set behind the preview pointer goes');

        $job = $this->holding('prod_former/b1');

        self::assertSame([], $former->retire($live));
        self::assertDirectoryExists($this->root.'/prod_former/b1');

        $job->stop(0);

        self::assertSame(['b1'], $former->retire($live));
        self::assertDirectoryDoesNotExist($this->root.'/prod_former');
        self::assertDirectoryExists($this->root.'/prod_live/b2');
    }

    #[Group('ACMS-CORE-0939')]
    public function testStaticOfSetWithoutCacheRootIsStray(): void
    {
        $cache = $this->root.'/prod';
        $assets = $this->root.'/assets';
        [$kept, $gone] = [str_repeat('a', 16), str_repeat('b', 16)];
        (new Filesystem())->mkdir([$cache.'_'.$kept, $assets.'/'.$kept, $assets.'/'.$gone, $assets.'/bundles']);

        self::assertSame([$assets.'/'.$gone, $assets.'/bundles'], Builds::strays($cache, $assets));

        (new Filesystem())->mkdir($cache);

        self::assertSame([$assets.'/'.$gone], Builds::strays($cache, $assets), 'static without a set belongs to the flat cache');
    }

    #[Group('ACMS-CORE-0045')]
    public function testBuildNameIsChecked(): void
    {
        $this->expectExceptionObject(new \LogicException('cache build name "../prod" is invalid'));

        $this->builds()->switchTo('../prod');
    }

    #[Group('ACMS-CORE-1284')]
    public function testBuildNameTakesTimeOfNoZone(): void
    {
        self::mockTime(new \DateTimeImmutable('2026-03-01 00:30', new \DateTimeZone('Europe/Moscow')));

        self::assertStringStartsWith('20260228213000-', Builds::fresh());
    }

    private function builds(string $set = ''): Builds
    {
        return new Builds($this->root.$set, $this->root.'-runtime'.$set);
    }

    private function set(string $root, string $build): Builds
    {
        $builds = $this->builds('/'.$root);
        $builds->switchTo($build);
        (new Filesystem())->mkdir($this->root.'/'.$root.'/'.$build);

        return $builds;
    }

    private function holding(string $build): Process
    {
        $process = new Process([\PHP_BINARY, '-r', sprintf(
            '$l = fopen(%s, "c"); flock($l, LOCK_SH); echo "held\n"; sleep(60);',
            var_export($this->root.'/'.$build.'.lock', true),
        )]);
        $process->start();
        $process->waitUntil(static fn (string $type, string $output): bool => str_contains($output, 'held'));

        return $process;
    }
}

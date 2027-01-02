<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Build;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

final class CopyTest extends TestCase
{
    private const SCRIPT = __DIR__.'/../../bin/adzercms-copy';
    private const LINKED = ['vendor/acme/widget/src/Widget.php', 'vendor/acme/widget/composer.json'];
    private const REWRITTEN = ['vendor/autoload.php', 'vendor/bin/widget', 'vendor/composer/installed.json', 'vendor/acme/plugin/composer.json', 'vendor/acme/plugin/src/Generated.php'];
    private const EXCLUDED = ['.env.local', 'var/log/prod.log', 'public/assets/app.js', 'files/photo.webp'];

    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir().'/adzercms-copy-'.bin2hex(random_bytes(4));
        $files = new Filesystem();
        foreach (['src/Kernel.php', ...self::LINKED, ...self::REWRITTEN, ...self::EXCLUDED] as $file) {
            $files->dumpFile($this->root.'/'.$file, $file);
        }
        $files->dumpFile($this->root.'/vendor/acme/plugin/composer.json', '{"type": "composer-plugin"}');
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->root);
    }

    #[Group('ACMS-CORE-0941')]
    #[Group('ACMS-CORE-1272')]
    public function testDependenciesOfCopyAreLinksExceptFilesRewrittenInPlace(): void
    {
        $copy = $this->root.'/var/stage';

        $this->copy('--vendor', $this->root, $copy, 'files');

        $shared = array_values(array_filter([...self::LINKED, ...self::REWRITTEN], fn (string $file): bool => fileinode($this->root.'/'.$file) === fileinode($copy.'/'.$file)));
        self::assertSame(self::LINKED, $shared);
        self::assertSame([], array_filter(self::REWRITTEN, fn (string $file): bool => file_get_contents($this->root.'/'.$file) !== file_get_contents($copy.'/'.$file)));
        self::assertSame([], array_filter(self::EXCLUDED, static fn (string $file): bool => file_exists($copy.'/'.$file)));
        self::assertFileExists($copy.'/src/Kernel.php');
    }

    #[Group('ACMS-CORE-0941')]
    public function testDirectoriesOfDependenciesTakeTheRightsOfThePlaceOfTheCopy(): void
    {
        $copy = $this->root.'/var/stage';
        chmod($this->root.'/vendor/acme/widget', 0777);
        $umask = umask(0022);

        try {
            $this->copy('--vendor', $this->root, $copy);
        } finally {
            umask($umask);
        }

        self::assertSame(0755, fileperms($copy.'/vendor/acme/widget') & 0777);
    }

    #[Group('ACMS-CORE-1298')]
    #[Group('ACMS-CORE-1272')]
    public function testRepeatedCopyWritesOnlyWhatDiffersInDependencies(): void
    {
        $files = new Filesystem();
        $copy = $this->root.'/var/stage';
        [$widget, $manifest] = self::LINKED;
        $files->dumpFile($this->root.'/vendor/acme/removed/Removed.php', '');
        $this->copy('--vendor', $this->root, $copy);
        $kept = fileinode($copy.'/vendor/autoload.php');
        $files->dumpFile($this->root.'/'.$widget, 'updated widget');
        $files->dumpFile($copy.'/vendor/composer/installed.json', 'installed in the copy');
        $files->dumpFile($copy.'/vendor/acme/added/Added.php', '');
        $files->remove($this->root.'/vendor/acme/removed');

        $this->copy('--vendor', $this->root, $copy);

        clearstatcache();
        self::assertSame('updated widget', file_get_contents($copy.'/'.$widget));
        self::assertSame(
            [fileinode($this->root.'/'.$widget), fileinode($this->root.'/'.$manifest), $kept],
            [fileinode($copy.'/'.$widget), fileinode($copy.'/'.$manifest), fileinode($copy.'/vendor/autoload.php')],
        );
        self::assertSame([], array_filter(self::REWRITTEN, fn (string $file): bool => file_get_contents($this->root.'/'.$file) !== file_get_contents($copy.'/'.$file) || fileinode($this->root.'/'.$file) === fileinode($copy.'/'.$file)));
        self::assertDirectoryDoesNotExist($copy.'/vendor/acme/removed');
        self::assertDirectoryDoesNotExist($copy.'/vendor/acme/added');
    }

    #[Group('ACMS-CORE-0941')]
    public function testRewrittenFileTakesTheTimeOfItsCopyAndTheSameOneKeepsIts(): void
    {
        $files = new Filesystem();
        $copy = $this->root.'/var/stage';
        [$changed, $same] = ['templates/changed.html.twig', 'src/Kernel.php'];
        $files->dumpFile($this->root.'/'.$changed, 'before');
        $this->copy($this->root, $copy);
        $built = time() - 600;
        array_map(static fn (string $file): bool => touch($copy.'/'.$file, $built), [$changed, $same]);
        $files->dumpFile($this->root.'/'.$changed, 'after');
        touch($this->root.'/'.$changed, $built - 600);

        $this->copy($this->root, $copy);

        clearstatcache();
        self::assertSame(['after', true, $built], [file_get_contents($copy.'/'.$changed), filemtime($copy.'/'.$changed) > $built, filemtime($copy.'/'.$same)], 'a build made before the copy is stale for the changed file alone');
    }

    #[Group('ACMS-CORE-0941')]
    public function testTreeTakesFilesOfCopyWithoutItsDependenciesAndExcludedPaths(): void
    {
        $files = new Filesystem();
        $copy = $this->root.'/var/stage';
        $files->dumpFile($copy.'/src/Added.php', '');
        $files->dumpFile($copy.'/vendor/acme/added/Added.php', '');

        $this->copy($copy, $this->root, 'files');

        self::assertSame(
            [true, false, false],
            array_map(fn (string $file): bool => file_exists($this->root.'/'.$file), ['src/Added.php', 'src/Kernel.php', 'vendor/acme/added/Added.php']),
        );
        self::assertSame([], array_filter([...self::LINKED, ...self::EXCLUDED], fn (string $file): bool => !file_exists($this->root.'/'.$file)));
    }

    private function copy(string ...$arguments): void
    {
        (new Process([self::SCRIPT, ...array_values($arguments)], $this->root))->mustRun();
    }
}

<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Asset;

use AdzerCMS\Core\Asset\LibraryResolver;
use AdzerCMS\Core\Asset\LibraryStorage;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\AssetMapper\ImportMap\ImportMapConfigReader;
use Symfony\Component\AssetMapper\ImportMap\RemotePackageDownloader;
use Symfony\Component\AssetMapper\ImportMap\Resolver\JsDelivrEsmResolver;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class LibraryFilesTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/adzercms-library-'.bin2hex(random_bytes(4));
        new Filesystem()->dumpFile($this->dir.'/importmap.php', '<?php return '.var_export(['@maker/lib' => ['version' => '1.2.0'], 'plain' => ['version' => '3.0.0']], true).';');
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->dir);
    }

    #[Group('ACMS-UI-0217')]
    public function testDeclaredFilesOfALibraryAreInstalledBesideItEvenWhenDeclaredLater(): void
    {
        self::assertSame(['@maker/lib', 'plain'], $this->install([]));
        self::assertSame([], $this->install([]));

        self::assertSame(['@maker/lib'], $this->install(['@maker/lib' => ['dist/kernel.wasm']]), 'only the library with a new file is taken again');
        self::assertStringEqualsFile($this->dir.'/vendor/@maker/lib/dist/kernel.wasm', '/npm/@maker/lib@1.2.0/dist/kernel.wasm');
        self::assertSame([], $this->install(['@maker/lib' => ['dist/kernel.wasm']]));
    }

    /**
     * @param array<string, list<string>> $files
     *
     * @return string[]
     */
    private function install(array $files): array
    {
        $client = new MockHttpClient(static fn (string $method, string $url): MockResponse => new MockResponse((string) parse_url($url, \PHP_URL_PATH)));
        $storage = new LibraryStorage($this->dir.'/vendor', $files);

        return new RemotePackageDownloader(
            $storage,
            new ImportMapConfigReader($this->dir.'/importmap.php', $storage),
            new LibraryResolver(new JsDelivrEsmResolver($client), $client, $files),
        )->downloadPackages();
    }
}

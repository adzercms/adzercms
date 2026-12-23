<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Module;

use AdzerCMS\Core\Module\Composition;
use AdzerCMS\Core\Module\Sources;
use AdzerCMS\Core\Module\Staging;
use AdzerCMS\Core\Module\Tree;
use AdzerCMS\Core\Tests\Container;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Filesystem\Filesystem;

final class StagingTest extends KernelTestCase
{
    use Container;

    private const OWN = ['type' => 'path', 'url' => 'modules/*'];

    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir().'/adzercms-staging-'.bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->root);
        parent::tearDown();
    }

    #[Group('ACMS-CORE-0946')]
    #[Group('ACMS-CORE-1273')]
    #[DataProvider('manifests')]
    public function testSourcesOfInstanceEnterManifestOfCopyOnlyWhenTheyDiffer(\Closure $repositories, bool $kept): void
    {
        $sources = self::service(Sources::class);
        $entries = $sources->entries();
        $manifest = json_encode(['name' => 'acme/site', 'keywords' => ['one line'], 'repositories' => $repositories(array_map(static fn (string $name, array $entry): array => ['name' => $name, ...$entry], array_keys($entries), $entries))], \JSON_THROW_ON_ERROR);
        (new Filesystem())->dumpFile($this->root.'/composer.json', $manifest);

        $composition = (new Staging(new Tree($this->root), $sources, $this->root.'/var/files'))->compose(['update', 'acme/widget'], []);

        self::assertInstanceOf(Composition::class, $composition);
        self::assertContains('--working-dir='.$this->root.'/var/stage', $composition->command);
        $copied = (string) file_get_contents($this->root.'/var/stage/composer.json');
        $decoded = json_decode($copied, true, flags: \JSON_THROW_ON_ERROR);
        self::assertSame($kept, $manifest === $copied);
        self::assertSame(
            [self::OWN, ...array_values($entries)],
            array_map(static fn (array $repository): array => array_diff_key($repository, ['name' => true]), array_values($decoded['repositories'])),
        );
        self::assertSame($manifest, file_get_contents($this->root.'/composer.json'));
    }

    /** @return iterable<string, array{\Closure(list<array<string, string>>): array<mixed>, bool}> */
    public static function manifests(): iterable
    {
        yield 'sources of the instance' => [static fn (array $entries): array => [self::OWN, ...$entries], true];
        yield 'no sources' => [static fn (array $entries): array => [self::OWN], false];
        yield 'another order' => [static fn (array $entries): array => [self::OWN, ...array_reverse($entries)], false];
        yield 'own repository after the sources' => [static fn (array $entries): array => [...$entries, self::OWN], false];
    }
}

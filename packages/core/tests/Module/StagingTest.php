<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Module;

use AdzerCMS\Core\Module\Catalog;
use AdzerCMS\Core\Module\Composition;
use AdzerCMS\Core\Module\Staging;
use AdzerCMS\Core\Module\Tree;
use AdzerCMS\Core\Tests\Container;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Filesystem\Filesystem;

final class StagingTest extends KernelTestCase
{
    use CatalogAnswers;
    use Container;

    private const OWN = ['type' => 'path', 'url' => 'modules/*'];

    private const REQUIRES = [
        'acme/till' => ['acme/payments', 'acme/theme', 'acme/library'],
        'acme/payments' => ['acme/ledger'],
        'acme/ledger' => ['acme/payments'],
        'acme/library' => [],
        'acme/kit' => ['acme/theme'],
        'acme/theme' => [],
        'acme/probe' => ['acme/probed'],
        'acme/probed' => [],
    ];

    private string $tree;

    protected function setUp(): void
    {
        $this->tree = sys_get_temp_dir().'/adzercms-staging-'.bin2hex(random_bytes(4));
        $this->answerCatalog();
        $this->root = ['metadata-url' => '/p2/%package%.json'];
        $this->collection['available-packages'] = ['acme/paid'];
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->tree);
        parent::tearDown();
    }

    /** @param \Closure(list<array<string, mixed>>): array<mixed> $repositories */
    #[Group('ACMS-CORE-0946')]
    #[Group('ACMS-CORE-1273')]
    #[DataProvider('manifests')]
    public function testSourcesOfInstanceEnterManifestOfCopyOnlyWhenTheyDiffer(\Closure $repositories, bool $kept): void
    {
        $catalog = self::service(Catalog::class);
        $entries = $catalog->entries();
        $manifest = json_encode(['name' => 'acme/site', 'keywords' => ['one line'], 'repositories' => $repositories(array_map(static fn (string $name, array $entry): array => ['name' => $name, ...$entry], array_keys($entries), $entries))], \JSON_THROW_ON_ERROR);
        (new Filesystem())->dumpFile($this->tree.'/composer.json', $manifest);

        $composition = (new Staging(new Tree($this->tree), $catalog, $this->tree.'/var/files'))->compose(['update', 'acme/widget'], []);

        self::assertInstanceOf(Composition::class, $composition);
        self::assertContains('--working-dir='.$this->tree.'/var/stage', $composition->command);
        $copied = (string) file_get_contents($this->tree.'/var/stage/composer.json');
        $decoded = json_decode($copied, true, flags: \JSON_THROW_ON_ERROR);
        self::assertSame($kept, $manifest === $copied);
        self::assertSame(
            [self::OWN, ...array_values($entries)],
            array_map(static fn (array $repository): array => array_diff_key($repository, ['name' => true]), array_values($decoded['repositories'])),
        );
        self::assertSame($manifest, file_get_contents($this->tree.'/composer.json'));
    }

    #[Group('ACMS-CORE-0940')]
    public function testManifestOfCopyRequiresInstalledPackageBeforeUpdate(): void
    {
        $catalog = self::service(Catalog::class);
        $manifest = json_encode(['name' => 'acme/site', 'repositories' => [self::OWN, ...array_values($catalog->entries())]], \JSON_THROW_ON_ERROR);
        (new Filesystem())->dumpFile($this->tree.'/composer.json', $manifest);
        (new Filesystem())->dumpFile($this->tree.'/modules/widget/composer.json', json_encode(['name' => 'acme/widget', 'version' => '1.2.0'], \JSON_THROW_ON_ERROR));

        $composition = (new Staging(new Tree($this->tree), $catalog, $this->tree.'/var/files'))->compose(['update', 'acme/widget'], [], ['acme/widget']);

        self::assertInstanceOf(Composition::class, $composition);
        self::assertSame(['acme/widget' => '^1.2'], json_decode((string) file_get_contents($this->tree.'/var/stage/composer.json'), true, flags: \JSON_THROW_ON_ERROR)['require'] ?? null);
        self::assertSame($manifest, file_get_contents($this->tree.'/composer.json'));
    }

    #[Group('ACMS-CORE-1294')]
    public function testSelectedModulesHeldOnlyByTheRemovedPackageAreNamed(): void
    {
        $files = new Filesystem();
        $files->dumpFile($this->tree.'/composer.json', json_encode(['require' => ['acme/till' => '*', 'acme/kit' => '*'], 'require-dev' => ['acme/probe' => '*']], \JSON_THROW_ON_ERROR));
        $files->dumpFile($this->tree.'/vendor/composer/installed.json', json_encode(['packages' => array_map(static fn (string $name, array $requires): array => ['name' => $name, 'require' => array_fill_keys($requires, '*')], array_keys(self::REQUIRES), self::REQUIRES)], \JSON_THROW_ON_ERROR));

        self::assertSame(
            ['acme/payments', 'acme/ledger'],
            (new Staging(new Tree($this->tree), self::service(Catalog::class), $this->tree.'/var/files'))->orphaned('acme/till', ['acme/till', 'acme/payments', 'acme/ledger', 'acme/theme', 'acme/probed', 'acme/absent']),
        );
    }

    /** @return iterable<string, array{\Closure(list<array<string, mixed>>): array<mixed>, bool}> */
    public static function manifests(): iterable
    {
        yield 'sources of the instance' => [static fn (array $entries): array => [self::OWN, ...$entries], true];
        yield 'no sources' => [static fn (array $entries): array => [self::OWN], false];
        yield 'another order' => [static fn (array $entries): array => [self::OWN, ...array_reverse($entries)], false];
        yield 'own repository after the sources' => [static fn (array $entries): array => [...$entries, self::OWN], false];
    }
}

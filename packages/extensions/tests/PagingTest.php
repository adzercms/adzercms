<?php

declare(strict_types=1);

namespace AdzerCMS\Extensions\Tests;

use AdzerCMS\Contracts\Module\Category;
use AdzerCMS\Contracts\Module\ExtensionType;
use AdzerCMS\Core\Ui\Table;
use AdzerCMS\Extensions\Repository\ExtensionRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bridge\Doctrine\Middleware\Debug\DebugDataHolder;
use Symfony\Component\HttpFoundation\Request;

final class PagingTest extends CatalogTestCase
{
    /**
     * @param \Closure(ExtensionRepository, Table): list<mixed> $listing
     * @param positive-int                                      $size
     */
    #[Group('ACMS-UI-0014')]
    #[Group('ACMS-UI-0093')]
    #[DataProvider('joins')]
    public function testListingPagesAndCountsByItsJoins(\Closure $listing, int $size, int $statements, bool $distinct): void
    {
        foreach (['acme/one' => ExtensionType::Module, 'acme/two' => ExtensionType::Theme, 'acme/three' => ExtensionType::Theme] as $name => $type) {
            $this->entry($name, $type, package: self::package('Kit', categories: [Category::Commerce, Category::Content]));
        }
        $this->em->clear();
        $table = Table::of(new Request(['page' => '2']), 'extensions', [], '', size: $size);
        $holder = self::service(DebugDataHolder::class, 'doctrine.debug_data_holder');
        $holder->reset();

        $rows = $listing(self::extensions(), $table);

        $sql = array_column(array_merge(...array_values($holder->getData())), 'sql');
        $counts = array_values(array_filter($sql, static fn (string $statement): bool => false !== stripos($statement, 'count(')));
        self::assertSame([1, 2, $statements, [$distinct]], [
            \count($rows),
            $table->pages(),
            \count($sql),
            array_map(static fn (string $count): bool => false !== stripos($count, 'distinct'), $counts),
        ]);
    }

    /** @return iterable<string, array{\Closure(ExtensionRepository, Table): list<mixed>, positive-int, int, bool}> */
    public static function joins(): iterable
    {
        yield 'collection' => [static fn (ExtensionRepository $extensions, Table $table): array => $extensions->published($table), 2, 3, true];
        yield 'single records' => [static fn (ExtensionRepository $extensions, Table $table): array => $extensions->page($table), 2, 2, false];
        yield 'grouped by the root' => [static fn (ExtensionRepository $extensions, Table $table): array => $table->paginate(
            $extensions->createQueryBuilder('e')->leftJoin('e.categories', 'c')->groupBy('e.id')->orderBy('e.name')->getQuery(),
        ), 2, 2, false];
        yield 'grouped by a field of several records' => [static fn (ExtensionRepository $extensions, Table $table): array => $table->paginate(
            $extensions->createQueryBuilder('e')->select('e.type')->groupBy('e.type')->orderBy('e.type')->getQuery(),
        ), 1, 2, false];
    }
}

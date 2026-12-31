<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Ui;

use AdzerCMS\Core\Ui\Column;
use AdzerCMS\Core\Ui\Filter;
use AdzerCMS\Core\Ui\Order;
use AdzerCMS\Core\Ui\Table;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

use function Symfony\Component\Translation\t;

final class TableTest extends TestCase
{
    /**
     * @param array<string, string> $query
     * @param list<string>          $expected
     */
    #[Group('ACMS-UI-0081')]
    #[Group('ACMS-UI-0098')]
    #[DataProvider('cuts')]
    public function testLeadRowsStayAboveTheSortedRecordsAndGoThroughTheSearchAndTheFilters(array $query, array $expected): void
    {
        $initial = Filter::select('initial', t('initial'), ['a' => 'a', 'b' => 'b', 'z' => 'z'])->by(static fn (string $row): string => $row[0]);
        $table = Table::of(new Request($query), 'list', [Column::live('name', t('name'), static fn (string $row): string => $row)], 'name',
            filters: [$initial], live: true);

        self::assertSame($expected, $table->rows(['beta', 'alpha', 'gamma'], ['zeta']));
    }

    /** @return iterable<string, array{array<string, string>, list<string>}> */
    public static function cuts(): iterable
    {
        yield 'ascending' => [[], ['zeta', 'alpha', 'beta', 'gamma']];
        yield 'descending' => [['sort' => 'name', 'order' => 'desc'], ['zeta', 'gamma', 'beta', 'alpha']];
        yield 'search past the lead' => [['q' => 'al'], ['alpha']];
        yield 'search of the lead' => [['q' => 'z'], ['zeta']];
        yield 'filter past the lead' => [['initial' => 'b'], ['beta']];
        yield 'filter of the lead' => [['initial' => 'z'], ['zeta']];
    }

    /**
     * @param list<mixed> $values
     * @param list<mixed> $ordered
     */
    #[Group('ACMS-UI-0098')]
    #[DataProvider('orders')]
    public function testRowsInMemoryGoInTheOrderOfTheLanguageAndOfTheirAmount(array $values, array $ordered): void
    {
        $locale = \Locale::getDefault();
        \Locale::setDefault('ru');
        try {
            $table = static fn (string $order): Table => Table::of(new Request(['sort' => 'value', 'order' => $order]), 'list', [Column::live('value', t('value'), static fn (mixed $row): mixed => $row)], 'value', live: true);

            self::assertSame($ordered, $table('asc')->rows($values));
            self::assertSame(array_reverse($ordered), $table('desc')->rows($values));
        } finally {
            \Locale::setDefault($locale);
        }
    }

    /** @return iterable<string, array{list<mixed>, list<mixed>}> */
    public static function orders(): iterable
    {
        [$early, $late] = [new \DateTimeImmutable('2026-01-02'), new \DateTimeImmutable('2026-10-01')];

        yield 'words' => [['Яблоко', 'арбуз', 'Ёлка', '10 мест', '9 мест'], ['9 мест', '10 мест', 'арбуз', 'Ёлка', 'Яблоко']];
        yield 'numbers' => [[10, null, '9.5', -3], [null, -3, '9.5', 10]];
        yield 'moments' => [[$late, null, $early], [null, $early, $late]];
    }

    /**
     * @param array<string, string>                      $query
     * @param array{list<string>, array<string, string>} $expected
     */
    #[Group('ACMS-UI-0097')]
    #[DataProvider('narrowings')]
    public function testQueryFilterNarrowsByTheValueOrByTheFilledField(array $query, array $expected): void
    {
        $table = Table::of(new Request($query), 'list', [Column::of('name', t('name'), 'e.name')], 'name', filters: [
            Filter::select('kind', t('kind'), ['a' => 'a', 'b' => 'b'])->on('e.kind'),
            Filter::select('state', t('state'), ['open' => 'open', 'closed' => 'closed'])->filled('e.closedAt', 'closed'),
        ]);

        self::assertSame($expected, $table->narrowing());
    }

    /** @return iterable<string, array{array<string, string>, array{list<string>, array<string, string>}}> */
    public static function narrowings(): iterable
    {
        yield 'none' => [[], [[], []]];
        yield 'value' => [['kind' => 'b'], [['e.kind = :filter_kind'], ['filter_kind' => 'b']]];
        yield 'filled' => [['state' => 'closed'], [['e.closedAt IS NOT NULL'], []]];
        yield 'empty' => [['state' => 'open'], [['e.closedAt IS NULL'], []]];
    }

    /**
     * @param array<string, string> $query
     * @param list<Filter>          $filters
     * @param list<string>          $shown
     */
    #[Group('ACMS-UI-0247')]
    #[Group('ACMS-UI-0248')]
    #[DataProvider('fields')]
    public function testListWithoutRecordsShowsOnlyTheFiltersThatMayBringThem(array $query, array $filters, int $total, array $shown): void
    {
        $table = Table::of(new Request($query), 'list', [Column::of('name', t('name'), 'e.name')], 'name', filters: $filters)->total($total);

        self::assertSame($shown, array_map(static fn (Filter $filter): string => $filter->name, $table->shownFilters()));
    }

    #[Group('ACMS-UI-0265')]
    #[Group('ACMS-UI-0266')]
    public function testEveryListIsSearchedAndTheCatalogOfTheSiteIsNot(): void
    {
        $request = new Request(['q' => 'alpha']);
        $names = static fn (Table $table): array => array_map(static fn (Filter $filter): string => $filter->name, $table->total(1)->shownFilters());
        $list = Table::of($request, 'list', [Column::of('name', t('name'), 'e.name')], 'name');

        self::assertSame('alpha', $list->term());
        self::assertSame(['q'], $names($list));
        self::assertSame([], $names(Table::catalog($request, 'catalog')));
    }

    #[Group('ACMS-UI-0265')]
    public function testRowsAreSearchedByTheirShownValuesUnlessTheSourceHasSearchedThem(): void
    {
        $request = new Request(['q' => 'other', 'side_q' => 'alpha']);
        $list = static fn (string $id): Table => Table::of($request, 'list', [Column::live('name', t('name'), static fn (string $row): string => $row)], 'name', live: true, id: $id);

        self::assertSame('alpha', Table::asked($request, 'side'));
        self::assertSame(['Alpha'], $list('side')->rows(['Alpha', 'Beta']));
        self::assertSame(['Alpha', 'Beta'], $list('side')->rows(['Alpha', 'Beta'], found: true));
    }

    #[Group('ACMS-UI-0265')]
    public function testSelectionThatLeavesTheSearchOutIsRefused(): void
    {
        $table = Table::of(new Request(['q' => 'alpha']), 'list', [Column::of('name', t('name'), 'e.name')], 'name');

        $this->expectException(\LogicException::class);
        $table->total(1);
    }

    /** @return iterable<string, array{array<string, string>, list<Filter>, int, list<string>}> */
    public static function fields(): iterable
    {
        $kind = Filter::select('kind', t('kind'), ['a' => 'a'])->on('e.kind');
        $state = Filter::select('state', t('state'), ['closed' => 'closed']);
        $tabs = Filter::tabs('cut', t('cut'), ['new' => 'new']);

        yield 'records' => [[], [$tabs, $kind], 1, ['q', 'kind']];
        yield 'nothing to narrow' => [[], [$kind], 0, []];
        yield 'nothing under the tab' => [['cut' => 'new'], [$tabs, $kind], 0, []];
        yield 'narrowed to nothing' => [['kind' => 'a'], [$kind], 0, ['q', 'kind']];
        yield 'an option beyond the default selection' => [[], [$kind, $state], 0, ['q', 'kind', 'state']];
    }

    /**
     * @param array<string, string> $query
     * @param list<string>          $rows
     */
    #[Group('ACMS-UI-0074')]
    #[DataProvider('arrangements')]
    public function testManualOrderHoldsUntilAColumnWithAnOrderSortsTheList(array $query, string $order, array $rows): void
    {
        $table = Table::of(new Request($query), 'list', [
            Column::of('name', t('name'), 'e.name')->with(static fn (string $row): string => $row),
            Column::plain('kind', t('kind')),
        ], 'name', order: Order::of('list_order', 'e.position', 'e.id'));

        self::assertSame([$order, $rows], [$table->order('x.id ASC'), $table->rows(['beta', 'alpha', 'gamma'])]);
    }

    /** @return iterable<string, array{array<string, string>, string, list<string>}> */
    public static function arrangements(): iterable
    {
        yield 'manual' => [[], 'ORDER BY e.position ASC, e.id ASC, x.id ASC', ['beta', 'alpha', 'gamma']];
        yield 'ascending' => [['sort' => 'name', 'order' => 'asc'], 'ORDER BY e.name ASC, x.id ASC', ['alpha', 'beta', 'gamma']];
        yield 'descending' => [['sort' => 'name', 'order' => 'desc'], 'ORDER BY e.name DESC, x.id ASC', ['gamma', 'beta', 'alpha']];
        yield 'column without order' => [['sort' => 'kind', 'order' => 'asc'], 'ORDER BY e.position ASC, e.id ASC, x.id ASC', ['beta', 'alpha', 'gamma']];
    }

    #[Group('ACMS-UI-0096')]
    #[DataProvider('declarations')]
    public function testLabelledColumnWithoutOrderOfItsListingIsRefusedOutsideTheManualOrder(Column $column, bool $live, ?Order $order, bool $refused): void
    {
        if ($refused) {
            $this->expectException(\LogicException::class);
        }

        $table = Table::of(new Request(), 'list', [$column], $column->key, live: $live, order: $order);

        self::assertSame([$column], $table->columns);
    }

    /** @return iterable<string, array{Column, bool, ?Order, bool}> */
    public static function declarations(): iterable
    {
        $field = Column::of('name', t('name'), 'e.name');
        $value = Column::live('name', t('name'), static fn (string $row): string => $row);
        $plain = Column::plain('name', t('name'));

        yield 'query by field' => [$field, false, null, false];
        yield 'query by value' => [$value, false, null, true];
        yield 'memory by value' => [$value, true, null, false];
        yield 'memory by field' => [$field, true, null, true];
        yield 'label without order' => [$plain, false, null, true];
        yield 'label in the manual order' => [$plain, false, Order::of('list_order', 'e.position'), false];
        yield 'no label' => [Column::plain('actions'), false, null, false];
    }
}

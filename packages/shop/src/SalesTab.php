<?php

declare(strict_types=1);

namespace AdzerCMS\Shop;

use AdzerCMS\Contracts\Ui\AdminEntry;
use AdzerCMS\Contracts\Ui\Tab;
use AdzerCMS\Contracts\Ui\Tabs;
use AdzerCMS\Core\Ui\Chart;
use AdzerCMS\Core\Ui\Column;
use AdzerCMS\Core\Ui\CurrencySign;
use AdzerCMS\Core\Ui\Filter;
use AdzerCMS\Core\Ui\Period;
use AdzerCMS\Core\Ui\Table;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Translation\StaticMessage;

use function Symfony\Component\Clock\now;
use function Symfony\Component\Translation\t;

final readonly class SalesTab implements Tabs
{
    public const string KEY = 'sales';
    private const string CURRENCY = 'currency';
    private const int TICKS = 12;
    private const int DAYS = 92;
    private const int MONTH = 31;

    public function __construct(private Revenue $revenue)
    {
    }

    public function page(): string
    {
        return self::ADMIN_DASHBOARD;
    }

    public function tabs(?int $subject): array
    {
        return [new Tab(self::KEY, t('shop.sales.title'), 150)];
    }

    public function tab(string $key, ?int $subject, Request $request, array $sticky): array
    {
        $now = now();
        $first = $this->revenue->first();
        $period = Period::of($request, $now);
        $since = max($period->since(), $first ?? $now);
        $until = min($period->until(), $now->setTime(0, 0)->modify('+1 day'));
        $totals = $this->revenue->totals($since, $until);
        $labels = array_map(static fn (string $currency): StaticMessage => new StaticMessage($currency), array_combine(array_keys($totals), array_keys($totals)));
        $own = array_key_first($totals);
        $choice = \count($totals) > 1 ? [Filter::tabs(self::CURRENCY, $labels[$own], \array_slice($labels, 1))] : [];
        $currency = Table::values($request, $choice)[self::CURRENCY] ?? $own;

        $table = Table::of($request, AdminEntry::Dashboard->route(), [
            Column::of('name', t('shop.column.name'), 'name'),
            Column::of('units', t('shop.sales.units'), 'units'),
            Column::of('revenue', t('shop.sales.revenue'), 'revenue'),
        ], 'revenue', t('shop.sales.empty'), false, filters: [...$choice, ...$period->filters((int) ($first ?? $now)->format('Y'), $now), Filter::search()], sticky: $sticky);

        $products = $period->narrow($this->revenue->products($currency), 'o.soldAt');
        if ('' !== $table->term()) {
            $products->andWhere(Filter::matching($products, $table->term(), ['p.name', 'i.name']));
        }
        $table->apply($products);

        return ['template' => '@Shop/admin/_sales.html.twig', 'context' => [
            'table' => $table,
            'rows' => $table->paginate($products->addOrderBy('product', \SortDirection::Descending)->getQuery()),
            'currency' => $currency,
            'total' => $totals[$currency],
            'chart' => $totals[$currency]['orders'] > 0 ? self::chart($currency, $this->revenue->days($currency, $since, $until)) : null,
        ]];
    }

    /** @param list<array{\DateTimeImmutable, string}> $days */
    private static function chart(string $currency, array $days): ?Chart
    {
        $count = \count($days);
        if (0 === $count) {
            return null;
        }
        $start = $days[0][0];
        $from = (float) $start->getTimestamp();
        $span = max(1.0, $days[$count - 1][0]->getTimestamp() - $from);
        [$start, $step] = $count > self::DAYS
            ? [$start->modify('first day of this month'), \sprintf('+%d months', ceil($count / self::MONTH / self::TICKS))]
            : [$start, \sprintf('+%d days', ceil($count / self::TICKS))];

        return Chart::of(
            t('shop.sales.by_day'),
            new CurrencySign($currency),
            [['key' => self::KEY, 'label' => null, 'points' => array_map(static fn (array $day): array => [(float) $day[0]->getTimestamp(), (float) $day[1]], $days)]],
            $from,
            $span,
            Chart::ticks($start, $from, $span, $step, 'core.moment.day_month'),
            'core.moment.day',
        );
    }
}

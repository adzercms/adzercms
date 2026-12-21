<?php

declare(strict_types=1);

namespace AdzerCMS\Invoices;

use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Ui\Column;
use AdzerCMS\Core\Ui\Filter;
use AdzerCMS\Core\Ui\Period;
use AdzerCMS\Core\Ui\Table;
use AdzerCMS\Invoices\Repository\InvoiceRepository;
use Symfony\Component\HttpFoundation\Request;

use function Symfony\Component\Translation\t;

final readonly class InvoiceRows
{
    public const TEMPLATE = '@Invoices/_invoices.html.twig';
    public const STATUS = 'status';

    public function __construct(private InvoiceRepository $invoices)
    {
    }

    /**
     * @param list<Filter>         $dates
     * @param array<string, mixed> $sticky
     *
     * @return array<string, mixed>
     */
    public function listing(Request $request, string $route, ?User $user, Period $period, array $dates, bool $operator = false, array $sticky = []): array
    {
        $table = Table::of($request, $route, array_values(array_filter([
            Column::of('number', t('invoices.column.number'), 'i.number'),
            null === $user ? Column::of('user', t('invoices.column.user'), 's.id')->aside() : null,
            Column::of('payer', t('invoices.column.payer'), 'i.payerRequisites.name')->aside(),
            Column::of('issued', t('invoices.column.issued'), 'i.issuedAt')->aside(),
            Column::of('amount', t('invoices.column.amount'), 'i.amount'),
            Column::of(self::STATUS, t('core.column.status'), 'i.status'),
            Column::plain('actions'),
        ])), 'issued', t('invoices.empty'), false, filters: array_merge(
            [Filter::search(), Filter::cases(self::STATUS, t('core.column.status'), InvoiceStatus::cases())->on('i.status')],
            $dates,
        ), sticky: $sticky);

        $builder = $this->invoices->searchQuery($table->term(), $user, $period);
        $table->apply($builder);

        return [
            'table' => $table,
            'operator' => $operator,
            'withUser' => null === $user,
            'rows' => $table->paginate($builder->addOrderBy('i.id', \SortDirection::Descending)->getQuery()),
            'totals' => $this->invoices->totals($user, $period),
        ];
    }
}

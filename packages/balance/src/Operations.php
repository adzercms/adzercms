<?php

declare(strict_types=1);

namespace AdzerCMS\Balance;

use AdzerCMS\Balance\Repository\LedgerEntryRepository;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Ui\Column;
use AdzerCMS\Core\Ui\Filter;
use AdzerCMS\Core\Ui\Labels;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Core\Ui\Period;
use AdzerCMS\Core\Ui\State;
use AdzerCMS\Core\Ui\Table;
use AdzerCMS\Payments\Entity\Payment;
use AdzerCMS\Payments\PaymentService;
use AdzerCMS\Payments\PaymentStatus;
use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\Request;

use function Symfony\Component\Clock\now;
use function Symfony\Component\Translation\t;

final readonly class Operations
{
    public const TEMPLATE = '@Balance/_operations.html.twig';

    public const ENTRY = 'entry';
    public const ORDER = 'order';

    private const DONE = 'done';

    public function __construct(
        private Connection $connection,
        private PaymentService $payments,
        private Kinds $kinds,
        private LedgerEntryRepository $entries,
    ) {
    }

    /**
     * @param array<string, mixed>       $sticky
     * @param list<array<string, mixed>> $creation
     *
     * @return array<string, mixed>
     */
    public function listing(Request $request, string $route, ?User $user, array $sticky, ?Period $period = null, ?LedgerKind $only = null, array $creation = []): array
    {
        $now = now();
        $period ??= Period::ledger($request, $now);
        $table = Table::of($request, $route, self::columns(null === $user), 'at', false,
            filters: [
                ...null === $only ? [Filter::select('kind', t('balance.column.kind'), $this->kinds->labels())->on('kind')] : [],
                Filter::select('status', t('core.column.status'), [self::DONE => State::Done->label()] + Labels::of([PaymentStatus::Pending, PaymentStatus::Confirmed, PaymentStatus::Rejected, PaymentStatus::Cancelled]))->on('status'),
                ...$period->filters($this->entries->firstYear($now, $user), $now),
            ],
            sticky: $sticky,
            creation: $creation,
        );

        return [
            'table' => $table,
            'withUser' => null === $user,
            'rows' => $this->page($table, $user, $period, $only),
        ];
    }

    public function find(?User $user, string $source, int $id): ?Operation
    {
        $row = $this->connection->fetchAssociative(
            \sprintf('%s WHERE ordinal = :id AND source = :source%s', self::union(), null === $user ? '' : ' AND owner_id = :owner'),
            ['id' => $id, 'source' => $source] + (null === $user ? [] : ['owner' => $user->getId()]),
        );

        return false === $row ? null : $this->operation($row);
    }

    /** @return list<Column> */
    private static function columns(bool $withUser): array
    {
        return array_values(array_filter([
            Column::of('number', t('balance.column.number'), 'ordinal')->aside(),
            Column::of('at', t('balance.column.at'), 'at'),
            $withUser ? Column::of('user', t('balance.column.user'), 'number') : null,
            Column::of('kind', t('balance.column.kind'), 'kind')->aside(),
            Column::of('description', t('balance.column.comment'), 'description')->aside(),
            Column::of('amount', t('balance.column.amount'), 'amount'),
            Column::of('status', t('core.column.status'), 'status'),
        ]));
    }

    /** @return list<Operation> */
    private function page(Table $table, ?User $user, Period $period, ?LedgerKind $only): array
    {
        [$where, $params] = self::narrowing($table, $user, $period, $only);
        $table->total((int) $this->connection->fetchOne(\sprintf('SELECT COUNT(*) FROM (%s %s) counted', self::union(), $where), $params));

        return array_map($this->operation(...), $this->connection->fetchAllAssociative(
            \sprintf('%s %s %s LIMIT %d OFFSET %d', self::union(), $where, $table->order('source ASC, ordinal DESC'), $table->size, $table->offset()),
            $params,
        ));
    }

    private static function union(): string
    {
        return 'SELECT * FROM ('
            .'SELECT e.occurred_at AS at, \''.self::ENTRY.'\' AS source, e.id AS ordinal, e.kind, e.description, e.amount, e.currency,'
            .' c.number AS payment, \''.self::DONE.'\' AS status, e.manual,'
            .' a.number, s.comment AS owner_comment, s.id AS owner_id, c.method AS method, c.operation_id AS operation_id'
            .' FROM ledger_entry e JOIN users s ON s.id = e.user_id JOIN balance_account a ON a.user_id = s.id'
            .' LEFT JOIN payment c ON c.id = e.payment_id'
            .' UNION ALL '
            .'SELECT p.created_at, \''.self::ORDER.'\', p.id, \''.EntryKind::Payment->value.'\', \'\', COALESCE(t.amount, p.amount), COALESCE(t.currency, \''.Money::CURRENCY.'\'),'
            .' p.number, p.status, FALSE, a.number, s.comment, s.id, p.method, p.operation_id'
            .' FROM payment p JOIN balance_account a ON a.number = p.payer JOIN users s ON s.id = a.user_id LEFT JOIN top_up_sum t ON t.payment_id = p.id'
            .' WHERE p.method <> \''.Payment::BINDING.'\' AND NOT EXISTS (SELECT 1 FROM ledger_entry l WHERE l.payment_id = p.id)'
            .') operations';
    }

    /** @return array{string, array<string, mixed>} */
    private static function narrowing(Table $table, ?User $user, Period $period, ?LedgerKind $only): array
    {
        [$where, $params] = $table->narrowing();
        [$since, $until] = $period->bounds();
        if (null !== $since && null !== $until) {
            $where[] = 'at >= :since';
            $where[] = 'at < :until';
            $params['since'] = $since->format('Y-m-d H:i:s');
            $params['until'] = $until->format('Y-m-d H:i:s');
        }

        if (null !== $user) {
            $where[] = 'owner_id = :owner';
            $params['owner'] = $user->getId();
        }

        if (null !== $only) {
            $where[] = 'kind = :kind';
            $params['kind'] = $only->key();
        }

        $term = $table->term();
        if ('' !== $term) {
            [$where[], $match] = Filter::matchingSql($term, ['number', 'owner_comment', 'description', 'payment', 'operation_id']);
            $params += $match;
        }

        return [[] === $where ? '' : 'WHERE '.implode(' AND ', $where), $params];
    }

    /** @param array<string, mixed> $row */
    private function operation(array $row): Operation
    {
        $done = self::DONE === $row['status'];
        $method = null !== $row['method'] ? (string) $row['method'] : null;

        return new Operation(
            (int) $row['ordinal'],
            (string) $row['source'],
            new \DateTimeImmutable((string) $row['at']),
            $this->kinds->of((string) $row['kind']),
            (string) $row['description'],
            (string) $row['amount'],
            (string) $row['currency'],
            $done ? null : PaymentStatus::from((string) $row['status']),
            null !== $row['payment'] ? (string) $row['payment'] : null,
            (string) $row['number'],
            null !== $row['owner_comment'] ? (string) $row['owner_comment'] : null,
            (int) $row['owner_id'],
            (bool) $row['manual'],
            $method,
            null !== $row['operation_id'] ? (string) $row['operation_id'] : null,
            $done && null !== $method && $this->payments->revocable($method),
        );
    }
}

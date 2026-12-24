<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Journal;

use AdzerCMS\Core\Account\LoginNames;
use AdzerCMS\Core\Ui\Column;
use AdzerCMS\Core\Ui\Filter;
use AdzerCMS\Core\Ui\Table;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\HttpFoundation\Request;

use function Symfony\Component\Clock\now;
use function Symfony\Component\Translation\t;

final readonly class Suspicions
{
    public const int DAYS = 30;

    /** @param iterable<Watch> $watches */
    public function __construct(
        #[AutowireIterator(Watch::class)]
        private iterable $watches,
        private LoginNames $names,
    ) {
    }

    public static function since(): \DateTimeImmutable
    {
        return now()->setTime(0, 0)->modify(\sprintf('-%d days', self::DAYS));
    }

    /** @return list<Suspicion> */
    public function all(): array
    {
        $since = self::since();

        return array_merge(...array_map(static fn (Watch $watch): array => $watch->suspicions($since), [...$this->watches]));
    }

    /**
     * @param list<Suspicion> $suspicions
     *
     * @return array{table: Table, rows: list<mixed>}
     */
    public function listing(Request $request, string $route, array $suspicions): array
    {
        $names = $this->names->ofMany(array_map(static fn (Suspicion $row) => $row->user, $suspicions));
        $table = Table::of($request, $route, [
            Column::live('day', t('core.journal.column.at'), static fn (Suspicion $row): \DateTimeImmutable => $row->day),
            Column::live('sign', t('core.journal.column.sign'), static fn (Suspicion $row): string => Column::scalar($row->sign)),
            Column::live('user', t('core.journal.column.user'), static fn (Suspicion $row): string => $names[(int) $row->user?->getId()] ?? ''),
            Column::live('record', t('core.journal.column.record'), static fn (Suspicion $row): string => Column::scalar($row->record))->aside(),
            Column::live('number', t('core.journal.column.number'), static fn (Suspicion $row): int => $row->number),
        ], 'day', t('core.journal.unsuspicious'), false, filters: [Filter::search()], live: true);

        return ['table' => $table, 'rows' => $table->rows($suspicions)];
    }
}

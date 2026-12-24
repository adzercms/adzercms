<?php

declare(strict_types=1);

namespace AdzerCMS\Mailing;

use AdzerCMS\Contracts\Ui\AdminEntry;
use AdzerCMS\Core\Entity\Notice;
use AdzerCMS\Core\Notice\Channels;
use AdzerCMS\Core\Notice\Status;
use AdzerCMS\Core\Repository\NoticeRepository;
use AdzerCMS\Core\Ui\Column;
use AdzerCMS\Core\Ui\Filter;
use AdzerCMS\Core\Ui\Period;
use AdzerCMS\Core\Ui\Table;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Clock\now;
use function Symfony\Component\Translation\t;

final readonly class SentMessages
{
    public function __construct(
        private NoticeRepository $notices,
        private Channels $channels,
    ) {
    }

    /**
     * @param array<string, mixed> $sticky
     *
     * @return array{table: Table, rows: list<Notice>}
     */
    public function ofChannel(string $channel, Request $request, string $route, array $sticky): array
    {
        $events = [];
        foreach ($this->notices->events() as $event) {
            $events[$event] = t($event);
        }
        $now = now();
        $period = Period::ledger($request, $now);
        $table = self::table($request, $route, Column::of('user', t('mailing.column.user'), 'n.user'), [
            Filter::search(),
            Filter::select('event', t('mailing.column.event'), $events)->on('n.event'),
            ...$period->filters($this->notices->firstYear($channel, $now), $now),
        ], $sticky);

        return ['table' => $table, 'rows' => $this->notices->journal($channel, $period, $table)];
    }

    /**
     * @param array<string, mixed> $sticky
     *
     * @return array{table: Table, rows: list<Notice>, labels: array<string, TranslatableInterface>}
     */
    public function ofUser(int $user, Request $request, array $sticky): array
    {
        $labels = [];
        foreach ($this->channels->all() as $channel) {
            $labels[$channel->key()] = $channel->label();
        }
        $table = self::table($request, AdminEntry::User->route(), Column::of('channel', t('mailing.channel'), 'n.channel'), [
            Filter::select('channel', t('mailing.channel'), $labels)->on('n.channel'),
        ], $sticky);

        return ['table' => $table, 'rows' => $this->notices->ofUser($user, $table), 'labels' => $labels];
    }

    /**
     * @param list<Filter>         $filters
     * @param array<string, mixed> $sticky
     */
    private static function table(Request $request, string $route, Column $other, array $filters, array $sticky): Table
    {
        return Table::of($request, $route, [
            Column::of('at', t('mailing.column.at'), 'n.createdAt'),
            Column::of('event', t('mailing.column.event'), 'n.event'),
            $other->aside(),
            Column::of('recipient', t('mailing.column.recipient'), 'n.recipient')->aside(),
            Column::of('body', t('mailing.column.body'), 'n.body')->aside(),
            Column::of('status', t('core.column.status'), 'n.status'),
        ], 'at', t('mailing.empty'), false,
            filters: [...$filters, Filter::cases('status', t('core.column.status'), Status::cases())->on('n.status')],
            sticky: $sticky,
        );
    }
}

<?php

declare(strict_types=1);

namespace AdzerCMS\Cabinet;

use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Repository\LoginRepository;
use AdzerCMS\Core\Session\Logins;
use AdzerCMS\Core\Session\LoginState;
use AdzerCMS\Core\Ui\Column;
use AdzerCMS\Core\Ui\Filter;
use AdzerCMS\Core\Ui\Table;
use Symfony\Component\HttpFoundation\Request;

use function Symfony\Component\Translation\t;

final class LoginRows
{
    private const STATE = 'state';

    public function __construct(
        private readonly Logins $logins,
        private readonly LoginRepository $registry,
    ) {
    }

    /**
     * @param array<string, mixed> $sticky
     *
     * @return array<string, mixed>
     */
    public function listing(Request $request, string $route, User $user, array $sticky): array
    {
        $live = $this->logins->settle($user);
        $current = Logins::current($request);
        $table = Table::of($request, $route, [
            Column::of('device', t('cabinet.sessions.column.device'), 'l.device'),
            Column::of('entered', t('cabinet.sessions.column.entered'), 'l.enteredAt')->aside(),
            Column::of('seen', t('cabinet.sessions.column.seen'), 'l.seenAt'),
            Column::of(self::STATE, t('core.column.status'), 'l.live')->aside(),
            Column::plain('actions'),
        ], self::STATE, t('cabinet.sessions.empty'), false, filters: [
            Filter::search(),
            Filter::cases(self::STATE, t('core.column.status'), LoginState::cases())->on('l.live'),
        ], sticky: $sticky);

        $builder = $this->registry->searchQuery($user, $table->term());
        $table->apply($builder);

        return [
            'table' => $table,
            'current' => $current,
            'others' => $live > 1,
            'rows' => $table->paginate($builder
                ->addOrderBy('CASE WHEN l.handle = :current THEN 0 ELSE 1 END', \SortDirection::Ascending)
                ->addOrderBy('l.seenAt', \SortDirection::Descending)
                ->addOrderBy('l.handle', \SortDirection::Ascending)
                ->setParameter('current', (string) $current)
                ->getQuery()),
        ];
    }
}

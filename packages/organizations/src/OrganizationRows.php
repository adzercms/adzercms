<?php

declare(strict_types=1);

namespace AdzerCMS\Organizations;

use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Ui\Activity;
use AdzerCMS\Core\Ui\Column;
use AdzerCMS\Core\Ui\Filter;
use AdzerCMS\Core\Ui\Table;
use AdzerCMS\Organizations\Repository\OrganizationRepository;
use Symfony\Component\HttpFoundation\Request;

use function Symfony\Component\Translation\t;

final class OrganizationRows
{
    public const TEMPLATE = '@Organizations/_organizations.html.twig';
    public const EVERYONE = 'everyone';
    public const STATE = 'state';

    public function __construct(private readonly OrganizationRepository $organizations)
    {
    }

    /**
     * @param array<string, mixed> $sticky
     *
     * @return array<string, mixed>
     */
    public function listing(Request $request, string $route, string $scope, ?User $owner = null, array $sticky = []): array
    {
        $everyone = self::EVERYONE === $scope;
        $operator = Organizations::OPERATOR === $scope;
        $table = Table::of($request, $route, array_values(array_filter([
            Column::of('name', t('organizations.column.name'), 'o.requisites.name'),
            Column::of('inn', t('organizations.column.inn'), 'o.requisites.inn')->aside(),
            $everyone ? Column::of('user', t('organizations.column.user'), 'u.id') : null,
            $operator ? Column::of('bank', t('organizations.column.bank'), 'o.requisites.bankName')->aside() : null,
            $operator ? Column::of('facsimile', t('organizations.column.facsimile'),
                'CASE WHEN o.signature IS NULL THEN 0 ELSE 1 END', 'CASE WHEN o.stamp IS NULL THEN 0 ELSE 1 END')->aside() : null,
            Column::of(self::STATE, t('core.column.status'), 'o.active'),
        ])), $everyone ? 'name' : self::STATE, t('organizations.empty'), $everyone, filters: $operator ? [] : [
            Filter::search(),
            Filter::cases(self::STATE, t('core.column.status'), Activity::cases())->on('o.active'),
        ], sticky: $sticky, id: $operator ? Organizations::OPERATOR : Table::ROWS);

        $builder = $this->organizations->searchQuery($owner, $everyone, $table->term());
        $table->apply($builder);

        return [
            'table' => $table,
            'scope' => $scope,
            'rows' => $table->paginate($builder
                ->addOrderBy('o.active', \SortDirection::Descending)
                ->addOrderBy('o.id', \SortDirection::Ascending)
                ->getQuery()),
        ];
    }
}

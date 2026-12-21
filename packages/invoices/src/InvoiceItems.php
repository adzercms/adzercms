<?php

declare(strict_types=1);

namespace AdzerCMS\Invoices;

use AdzerCMS\Contracts\Ui\AdminEntry;
use AdzerCMS\Contracts\Ui\Area;
use AdzerCMS\Contracts\Ui\Menu;
use AdzerCMS\Contracts\Ui\MenuItem;
use AdzerCMS\Contracts\Ui\Tab;
use AdzerCMS\Contracts\Ui\Tabs;
use AdzerCMS\Core\Repository\UserRepository;
use AdzerCMS\Core\Ui\Period;
use AdzerCMS\Organizations\OrganizationRows;
use AdzerCMS\Organizations\Organizations;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

use function Symfony\Component\Clock\now;
use function Symfony\Component\Translation\t;

final readonly class InvoiceItems implements Menu, Tabs
{
    private const ORGANIZATIONS = 'organizations';
    private const INVOICES = 'invoices';

    public function __construct(
        private Invoices $invoices,
        private InvoiceRows $invoiceRows,
        private OrganizationRows $organizationRows,
        private UserRepository $users,
    ) {
    }

    public function items(Area $area): array
    {
        if (Area::Admin === $area) {
            return [new MenuItem('admin_invoices', t('invoices.menu.invoices'), 400, ['admin_invoice', 'admin_bank', 'admin_inflow'])];
        }

        if (!$this->invoices->ready()) {
            return [];
        }

        $group = t('invoices.menu.business');

        return [
            new MenuItem('cabinet_organizations', t('invoices.menu.organizations'), 400, ['organization_'], $group),
            new MenuItem('cabinet_invoices', t('invoices.menu.invoices'), 410, ['cabinet_invoice', 'invoice_'], $group),
        ];
    }

    public function page(): string
    {
        return self::ADMIN_USER;
    }

    public function tabs(?int $subject): array
    {
        return $this->invoices->ready() ? [
            new Tab(self::ORGANIZATIONS, t('invoices.menu.organizations'), 400),
            new Tab(self::INVOICES, t('invoices.menu.invoices'), 410),
        ] : [];
    }

    public function tab(string $key, ?int $subject, Request $request, array $sticky): array
    {
        $user = $this->users->find((int) $subject) ?? throw new NotFoundHttpException();
        $scope = (string) $user->getId();

        if (self::ORGANIZATIONS === $key) {
            return ['template' => OrganizationRows::TEMPLATE, 'context' => $this->organizationRows->listing($request, AdminEntry::User->route(), $scope, $user, $sticky) + [
                'heading' => t('invoices.menu.organizations'),
                'actions' => [Organizations::adding($scope)],
            ]];
        }

        $now = now();
        $period = Period::ledger($request, $now);

        return ['template' => InvoiceRows::TEMPLATE, 'context' => $this->invoiceRows->listing(
            $request,
            AdminEntry::User->route(),
            $user,
            $period,
            $period->filters((int) $now->format('Y') - 1, $now),
            operator: true,
            sticky: $sticky,
        ) + [
            'heading' => t('invoices.menu.invoices'),
            'actions' => [[] === $this->invoices->payers($user)
                ? Organizations::adding($scope)
                : ['route' => 'admin_user_invoice_form', 'params' => ['id' => $user->getId()], 'label' => t('invoices.action.issue')]],
        ]];
    }
}

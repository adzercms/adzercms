<?php

declare(strict_types=1);

namespace AdzerCMS\Balance\Ui;

use AdzerCMS\Balance\Controller\Admin\FinanceController;
use AdzerCMS\Balance\Operations;
use AdzerCMS\Balance\Places;
use AdzerCMS\Contracts\Ui\Tab;
use AdzerCMS\Contracts\Ui\Tabs;
use Symfony\Component\HttpFoundation\Request;

use function Symfony\Component\Translation\t;

final readonly class FinanceTabs implements Tabs
{
    public const OPERATIONS = 'operations';

    public function __construct(private Operations $operations)
    {
    }

    public function page(): string
    {
        return Places::FINANCE;
    }

    public function tabs(?int $subject): array
    {
        return [new Tab(self::OPERATIONS, t('balance.tab.operations'), 200)];
    }

    public function tab(string $key, ?int $subject, Request $request, array $sticky): array
    {
        return ['template' => Operations::TEMPLATE, 'context' => $this->operations->listing($request, FinanceController::PAGE, null, $sticky)];
    }
}

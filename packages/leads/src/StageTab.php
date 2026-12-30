<?php

declare(strict_types=1);

namespace AdzerCMS\Leads;

use AdzerCMS\Contracts\Ui\AdminEntry;
use AdzerCMS\Contracts\Ui\Tab;
use AdzerCMS\Contracts\Ui\Tabs;
use AdzerCMS\Core\Ui\Column;
use AdzerCMS\Core\Ui\Order;
use AdzerCMS\Core\Ui\Table;
use AdzerCMS\Leads\Entity\Stage;
use AdzerCMS\Leads\Repository\StageRepository;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

final readonly class StageTab implements Tabs
{
    public const KEY = 'lead-stages';
    public const TEMPLATE = '@Leads/admin/_stages.html.twig';

    public function __construct(private StageRepository $stages)
    {
    }

    public function page(): string
    {
        return self::ADMIN_REFERENCES;
    }

    public function tabs(?int $subject): array
    {
        return [new Tab(self::KEY, t('leads.tab.stages'), 200)];
    }

    public function tab(string $key, ?int $subject, Request $request, array $sticky): array
    {
        return ['template' => self::TEMPLATE, 'context' => $this->listing($request)];
    }

    /** @return array<string, mixed> */
    public function listing(Request $request): array
    {
        $table = Table::of($request, AdminEntry::References->route(), [
            Column::live('label', t('leads.stage.title'), static fn (Stage $row): TranslatableInterface => $row->label()),
            Column::live('group', t('leads.stage.group'), static fn (Stage $row): TranslatableInterface => $row->getGroup()->label()),
            Column::plain('actions'),
        ], 'label', sticky: ['tab' => self::KEY], order: Order::of('admin_lead_stages_order'), live: true, creation: [['route' => 'admin_lead_stage_new', 'params' => [], 'label' => t('leads.stage.add')]]);

        return ['table' => $table, 'rows' => $table->rows($this->stages->funnel())];
    }
}

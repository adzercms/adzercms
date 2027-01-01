<?php

declare(strict_types=1);

namespace AdzerCMS\Admin;

use AdzerCMS\Contracts\Setting\Page;
use AdzerCMS\Contracts\Ui\Area;
use AdzerCMS\Contracts\Ui\Fragment;
use AdzerCMS\Contracts\Ui\MenuItem;
use AdzerCMS\Core\Ui\Column;
use AdzerCMS\Core\Ui\Filter;
use AdzerCMS\Core\Ui\Menus;
use AdzerCMS\Core\Ui\Table;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

use function Symfony\Component\Translation\t;

// ACMS-UI-0295
final readonly class MenuItems implements Fragment
{
    public const PAGE = Page::Menu;

    public function __construct(
        private RequestStack $requests,
        private Menus $menus,
        private TranslatorInterface $translator,
    ) {
    }

    public function place(): string
    {
        return self::ADMIN_SETTINGS.self::PAGE->value;
    }

    public function fragment(?int $subject): array
    {
        $rows = [];
        foreach (Area::cases() as $area) {
            foreach ($this->menus->whole($area) as ['group' => $group, 'items' => $entries]) {
                foreach ($entries as ['item' => $item]) {
                    $rows[] = ['area' => $area->value, 'group' => $group->trans($this->translator), 'item' => $this->menus->drawn($item)];
                }
            }
        }
        /** @param array{area: string, group: string, item: MenuItem} $row */
        $group = static fn (array $row): string => $row['group'];
        $table = Table::of($this->requests->getCurrentRequest() ?? throw new \LogicException('the items of the menu render within a request'), 'admin_settings', [
            Column::live('name', t('admin.menu_items.name'), static fn (array $row): TranslatableInterface => $row['item']->label),
            Column::live('group', t('admin.menu_items.group'), $group),
        ], '', filters: [
            Filter::select('group', t('admin.menu_items.group'), array_column($rows, 'group', 'group'))->by($group),
        ], sticky: ['page' => self::PAGE->value], live: true, id: 'menu');

        return ['template' => '@Admin/admin/_menu_items.html.twig', 'context' => ['table' => $table, 'rows' => $table->rows($rows)]];
    }
}

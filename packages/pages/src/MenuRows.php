<?php

declare(strict_types=1);

namespace AdzerCMS\Pages;

use AdzerCMS\Core\Site\Zones;
use AdzerCMS\Core\Site\ZoneTabs;
use AdzerCMS\Core\Ui\Column;
use AdzerCMS\Core\Ui\Order;
use AdzerCMS\Core\Ui\SiteNav;
use AdzerCMS\Core\Ui\Table;
use AdzerCMS\Pages\Controller\Admin\MenuController;
use Symfony\Component\HttpFoundation\Request;

use function Symfony\Component\Translation\t;

final readonly class MenuRows
{
    public const TEMPLATE = '@Pages/admin/_menu.html.twig';
    public const SEPARATOR = ', ';

    public function __construct(
        private PageMenu $menu,
        private SiteNav $nav,
        private Site $site,
        private Zones $zones,
    ) {
    }

    /** @return array<string, mixed> */
    public function listing(Request $request, ?string $zone): array
    {
        $placed = $this->zones->within($zone, fn (): array => $this->menu->placed($this->nav->sections()));
        $own = null !== ($placed[0]['entry'] ?? null);
        $table = Table::of($request, MenuController::LIST, [
            Column::plain(MenuForm::LABEL, t('pages.menu.label')),
            Column::plain(MenuForm::ADDRESS, t('pages.menu.address')),
            Column::plain('shown', t('pages.menu.shown')),
            Column::plain('actions'),
        ], MenuForm::LABEL, t('pages.menu.empty'), sticky: [ZoneTabs::PARAMETER => $zone], order: Order::of(MenuController::ORDER, 'm.position', 'm.id'));

        $rows = array_map(function (array $item): array {
            ['entry' => $entry, 'links' => $links] = $item;
            $page = $entry?->getPage();

            return [
                'id' => $entry?->getId(),
                'label' => implode(self::SEPARATOR, array_column($links, 'label')) ?: (null === $page ? (string) $entry?->getSection() : $this->site->label($page)),
                'address' => implode(self::SEPARATOR, array_column($links, 'url')) ?: $page?->getPath() ?? '',
                'shown' => [] !== $links,
            ];
        }, $placed);

        return ['table' => $table, 'rows' => $table->rows($rows), 'own' => $own];
    }
}

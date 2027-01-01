<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Ui;

use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Contracts\Setting\Type;
use AdzerCMS\Contracts\Ui\Area;
use AdzerCMS\Contracts\Ui\Menu;
use AdzerCMS\Contracts\Ui\MenuCatalog;
use AdzerCMS\Contracts\Ui\MenuIcon;
use AdzerCMS\Contracts\Ui\MenuItem;
use AdzerCMS\Core\Setting\Settings;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\Service\ResetInterface;
use Symfony\Contracts\Translation\TranslatableInterface;
use Twig\Attribute\AsTwigFunction;

use function Symfony\Component\Translation\t;

/**
 * @phpstan-type Page array{item: MenuItem, active: bool}
 * @phpstan-type Entry array{item: MenuItem, active: bool, count: ?int, tabs: list<Page>}
 * @phpstan-type Group array{group: TranslatableInterface, items: list<Entry>}
 */
final class Menus implements ResetInterface
{
    // ACMS-UI-0294
    public const FOLDED = 'menu_folded';
    private const ICON = 'menu.';

    /** @var array<string, list<Group>> */
    private array $built = [];

    /**
     * @param iterable<Menu>        $menus
     * @param iterable<MenuCatalog> $catalogs
     */
    public function __construct(
        #[AutowireIterator(Menu::class)]
        private readonly iterable $menus,
        #[AutowireIterator(MenuCatalog::class)]
        private readonly iterable $catalogs,
        private readonly RequestStack $requests,
        private readonly Settings $settings,
    ) {
    }

    /** @return list<Group> */
    #[AsTwigFunction('menu')]
    public function of(string $area): array
    {
        return $this->built[$area] ??= $this->build(Area::from($area));
    }

    /** @return list<Entry> */
    public function entries(Area $area): array
    {
        return array_merge(...array_column($this->of($area->value), 'items'));
    }

    /** @return list<Page> */
    public function pages(Area $area): array
    {
        return array_merge(...array_map(static fn (array $entry): array => $entry['tabs'] ?: [$entry], $this->entries($area)));
    }

    // ACMS-UI-0260
    /** @return Entry|null */
    #[AsTwigFunction('admin_section')]
    public function section(): ?array
    {
        $parameters = array_keys((array) $this->requests->getMainRequest()?->attributes->get('_route_params'));

        return array_any($parameters, static fn (string $name): bool => !str_starts_with($name, '_'))
            ? null
            : array_find($this->entries(Area::Admin), static fn (array $entry): bool => $entry['active'] && [] !== $entry['tabs']);
    }

    /** @return list<Entry> */
    #[AsTwigFunction('bar')]
    public function bar(string $area): array
    {
        $entries = array_values(array_filter($this->entries(Area::from($area)), static fn (array $entry): bool => $entry['item']->bar));
        usort($entries, static fn (array $left, array $right): int => $left['item']->weight <=> $right['item']->weight);

        return $entries;
    }

    #[AsTwigFunction('menu_folded')]
    public function folded(): bool
    {
        return '1' === $this->requests->getMainRequest()?->cookies->get(self::FOLDED);
    }

    public function reset(): void
    {
        $this->built = [];
    }

    // ACMS-UI-0295
    /** @return list<Group> */
    public function whole(Area $area): array
    {
        $items = [];
        foreach ([$this->offered($area), ...array_map(static fn (MenuCatalog $catalog): array => $catalog->catalog($area), [...$this->catalogs])] as $part) {
            foreach ($part as $item) {
                $items[$item->route] ??= $item;
            }
        }

        return self::grouped($area, array_values($items), '');
    }

    // ACMS-UI-0308
    public static function icon(MenuItem $item): Field
    {
        return new Field(self::ICON.$item->route, $item->label, Type::Choice, choices: Labels::of(MenuIcon::cases()));
    }

    public function drawn(MenuItem $item): MenuItem
    {
        $icon = MenuIcon::tryFrom($this->settings->get(self::ICON.$item->route));

        return null === $icon ? $item : $item->drawn($icon);
    }

    /** @return list<Group> */
    private function build(Area $area): array
    {
        return self::grouped($area, array_map($this->drawn(...), $this->offered($area)), (string) ($this->requests->getMainRequest()?->attributes->get('_route') ?? ''));
    }

    /** @return list<MenuItem> */
    private function offered(Area $area): array
    {
        $items = [];
        foreach ($this->menus as $menu) {
            $items = [...$items, ...$menu->items($area)];
        }

        return $items;
    }

    /**
     * @param list<MenuItem> $items
     *
     * @return list<Group>
     */
    private static function grouped(Area $area, array $items, string $route): array
    {
        // ACMS-UI-0253
        $order = static fn (MenuItem $item): array => [null === $item->group, $item->weight];
        usort($items, static fn (MenuItem $left, MenuItem $right): int => $order($left) <=> $order($right));

        $own = match ($area) {
            Area::Admin => t('core.menu.admin'),
            Area::Cabinet => t('core.menu.record'),
        };
        $current = self::current($items, $route);
        $labels = [];
        $entries = [];
        foreach (self::sectioned(array_map(static fn (MenuItem $item): array => ['item' => $item, 'active' => $item === $current], $items)) as $entry) {
            $group = $entry['item']->group ?? $own;
            $index = array_search($group, $labels, false);
            if (false === $index) {
                $index = \count($labels);
                $labels[] = $group;
            }
            $entries[$index][] = $entry;
        }

        return array_map(static fn (TranslatableInterface $group, array $items): array => ['group' => $group, 'items' => $items], $labels, $entries);
    }

    // ACMS-CORE-1378
    /**
     * @param list<Page> $pages
     *
     * @return list<Entry>
     */
    private static function sectioned(array $pages): array
    {
        $heads = array_map(
            static fn (array $page): string => $page['item']->route,
            array_filter($pages, static fn (array $page): bool => null === $page['item']->section),
        );
        $tabs = [];
        $entries = [];
        foreach ($pages as $page) {
            $section = $page['item']->section?->value;
            if (null !== $section && \in_array($section, $heads, true)) {
                $tabs[$section][] = $page;
            } else {
                $entries[] = $page;
            }
        }

        return array_map(static function (array $page) use ($tabs): array {
            $own = [$page, ...$tabs[$page['item']->route] ?? []];
            $counts = array_filter(array_map(static fn (array $tab): ?int => $tab['item']->count, $own), is_int(...));

            return [
                'item' => $page['item'],
                'active' => array_any($own, static fn (array $tab): bool => $tab['active']),
                'count' => [] === $counts ? null : array_sum($counts),
                'tabs' => \count($own) > 1 ? $own : [],
            ];
        }, $entries);
    }

    /**
     * @param list<MenuItem>       $items
     * @param array<string, mixed> $parameters
     */
    public static function current(array $items, string $route, array $parameters = []): ?MenuItem
    {
        $current = null;
        $closest = [0, 0];
        foreach ($items as $item) {
            if (null !== $item->fragment || array_intersect_key($parameters, $item->parameters) != $item->parameters) {
                continue;
            }
            $lengths = array_map(\strlen(...), array_filter($item->routes, static fn (string $prefix): bool => str_starts_with($route, $prefix)));
            $match = [$route === $item->route ? \PHP_INT_MAX : max([0, ...$lengths]), \count($item->parameters)];
            if ($match[0] > 0 && $match > $closest) {
                [$current, $closest] = [$item, $match];
            }
        }

        return $current;
    }
}

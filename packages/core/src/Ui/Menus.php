<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Ui;

use AdzerCMS\Contracts\Ui\Area;
use AdzerCMS\Contracts\Ui\Menu;
use AdzerCMS\Contracts\Ui\MenuItem;
use AdzerCMS\Core\Module\Bundles;
use AdzerCMS\Core\Module\Registry;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Service\ResetInterface;
use Symfony\Contracts\Translation\TranslatableInterface;
use Twig\Attribute\AsTwigFunction;

use function Symfony\Component\Translation\t;

/** @phpstan-type Group array{group: TranslatableInterface, key: string, open: bool, count: int, items: list<array{item: MenuItem, active: bool, module: ?string}>} */
final class Menus implements ResetInterface
{
    // ACMS-UI-0254
    public const COOKIE = 'menu';
    private const SEPARATOR = '|';

    /** @var array<string, list<Group>> */
    private array $built = [];

    /** @param iterable<Menu> $menus */
    public function __construct(
        #[AutowireIterator(Menu::class)]
        private readonly iterable $menus,
        private readonly RequestStack $requests,
        private readonly Bundles $bundles,
    ) {
    }

    /** @return list<Group> */
    #[AsTwigFunction('menu')]
    public function of(string $area): array
    {
        return $this->built[$area] ??= $this->build(Area::from($area));
    }

    /** @return list<array{item: MenuItem, active: bool, module: ?string}> */
    #[AsTwigFunction('bar')]
    public function bar(string $area): array
    {
        $entries = array_values(array_filter(
            array_merge(...array_column($this->of($area), 'items')),
            static fn (array $entry): bool => null !== $entry['item']->icon,
        ));
        usort($entries, static fn (array $left, array $right): int => $left['item']->weight <=> $right['item']->weight);

        return $entries;
    }

    public function reset(): void
    {
        $this->built = [];
    }

    /** @return list<Group> */
    private function build(Area $area): array
    {
        $route = (string) ($this->requests->getMainRequest()?->attributes->get('_route') ?? '');
        $items = [];
        $modules = [];
        foreach ($this->menus as $menu) {
            $bundle = $this->bundles->find($menu);
            foreach ($menu->items($area) as $item) {
                $items[] = $item;
                $modules[spl_object_id($item)] = null === $bundle ? null : Registry::lowerKey($bundle);
            }
        }
        // ACMS-UI-0253
        $order = static fn (MenuItem $item): array => [null === $item->group, $item->weight];
        usort($items, static fn (MenuItem $left, MenuItem $right): int => $order($left) <=> $order($right));

        $own = match ($area) {
            Area::Admin => t('core.menu.admin'),
            Area::Cabinet => t('core.menu.record'),
        };
        $current = self::current($items, $route);
        $opened = explode(self::SEPARATOR, (string) $this->requests->getMainRequest()?->cookies->getString(self::COOKIE));
        $labels = [];
        $entries = [];
        foreach ($items as $item) {
            $entry = ['item' => $item, 'active' => $item === $current, 'module' => $modules[spl_object_id($item)]];
            $group = $item->group ?? $own;
            $index = array_search($group, $labels, false);
            if (false === $index) {
                $labels[] = $group;
                $entries[] = [$entry];
            } else {
                $entries[$index][] = $entry;
            }
        }

        return array_map(static function (TranslatableInterface $group, array $items) use ($area, $opened): array {
            $key = $group instanceof TranslatableMessage ? $group->getMessage() : $area->value;

            return [
                'group' => $group,
                'key' => $key,
                'open' => \in_array($key, $opened, true) || array_any($items, static fn (array $entry): bool => $entry['active']),
                'count' => array_sum(array_map(static fn (array $entry): int => (int) $entry['item']->count, $items)),
                'items' => $items,
            ];
        }, $labels, $entries);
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

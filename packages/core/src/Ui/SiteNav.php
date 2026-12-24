<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Ui;

use AdzerCMS\Contracts\Ui\MenuItem;
use AdzerCMS\Contracts\Ui\SiteLink;
use AdzerCMS\Contracts\Ui\SiteMenu;
use AdzerCMS\Contracts\Ui\SiteSections;
use AdzerCMS\Core\Http\RouteKey;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Attribute\AsTwigFunction;

final readonly class SiteNav
{
    private const MENU = '_site_menu';

    private ?SiteMenu $menu;

    /**
     * @param iterable<SiteSections> $sections
     * @param iterable<SiteMenu>     $menus
     */
    public function __construct(
        #[AutowireIterator(SiteSections::class)]
        private iterable $sections,
        #[AutowireIterator(SiteMenu::class)]
        iterable $menus,
        private UrlGeneratorInterface $urls,
        private RequestStack $requests,
        private TranslatorInterface $translator,
    ) {
        $this->menu = [...$menus][0] ?? null;
    }

    /** @param list<SiteLink> $links */
    public static function replace(Request $request, array $links): void
    {
        $request->attributes->set(self::MENU, $links);
    }

    /** @return list<SiteLink> */
    #[AsTwigFunction('site_menu')]
    public function items(): array
    {
        $replaced = $this->requests->getMainRequest()?->attributes->get(self::MENU);
        if (\is_array($replaced)) {
            return array_values(array_filter($replaced, static fn (mixed $link): bool => $link instanceof SiteLink));
        }
        $sections = $this->sections();

        return $this->menu?->arrange($sections) ?? array_values($sections);
    }

    /** @return array<string, SiteLink> */
    public function sections(): array
    {
        $items = [];
        foreach ($this->sections as $declared) {
            array_push($items, ...$declared->sections());
        }
        usort($items, static fn (MenuItem $left, MenuItem $right): int => $left->weight <=> $right->weight);
        $request = $this->requests->getMainRequest();
        $current = Menus::current($items, (string) $request?->attributes->get('_route'), (array) $request?->attributes->get('_route_params'));
        $opened = $request?->getBaseUrl().$request?->getPathInfo();

        $links = [];
        foreach ($items as $item) {
            $links[RouteKey::of($item->route, $item->parameters, $item->fragment)] = new SiteLink($item->label->trans($this->translator), $this->address($item, $opened), $item === $current, icon: $item->icon, count: $item->count);
        }

        return $links;
    }

    private function address(MenuItem $item, string $opened): string
    {
        $path = $this->urls->generate($item->route, $item->parameters);

        return null === $item->fragment ? $path : ($path === $opened ? '' : $path).'#'.$item->fragment;
    }
}

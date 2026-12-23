<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Place;

use AdzerCMS\Core\Ui\PageTabs;
use AdzerCMS\Shop\Products;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatableInterface;
use Twig\Attribute\AsTwigFunction;

use function Symfony\Component\Translation\t;

final readonly class ProductTabs
{
    public const PRODUCTS = 'admin_shop_products';
    public const CATEGORIES = 'admin_shop_categories';
    public const TAB = 'tab';

    public function __construct(private PageTabs $tabs, private Products $products, private UrlGeneratorInterface $urls)
    {
    }

    /** @return list<array{label: TranslatableInterface, count: ?int, href: string, active: bool}> */
    #[AsTwigFunction('shop_product_tabs')]
    public function all(string $active): array
    {
        $counts = $this->products->counts();
        $tabs = [
            ['label' => t('shop.tab.products'), 'count' => $counts['products'], 'href' => $this->urls->generate(self::PRODUCTS), 'active' => self::PRODUCTS === $active],
            ['label' => t('shop.tab.categories'), 'count' => $counts['categories'], 'href' => $this->urls->generate(self::CATEGORIES), 'active' => self::CATEGORIES === $active],
        ];
        foreach ($this->tabs->of(Places::ADMIN_PRODUCTS, null) as $key => ['tab' => $tab]) {
            $tabs[] = ['label' => $tab->label, 'count' => $tab->count, 'href' => $this->urls->generate(self::PRODUCTS, [self::TAB => $key]), 'active' => $key === $active];
        }

        return $tabs;
    }

    /** @return array{template: string, context: array<string, mixed>}|null */
    public function fragment(string $key, Request $request): ?array
    {
        return $this->tabs->render($this->tabs->of(Places::ADMIN_PRODUCTS, null), $key, null, $request, [self::TAB => $key]);
    }
}

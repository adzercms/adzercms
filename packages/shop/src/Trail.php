<?php

declare(strict_types=1);

namespace AdzerCMS\Shop;

use AdzerCMS\Core\Seo\Breadcrumbs;
use AdzerCMS\Shop\Controller\StorefrontController;
use AdzerCMS\Shop\Entity\Category;
use AdzerCMS\Shop\Entity\Product;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/** @phpstan-import-type Link from Breadcrumbs */
final readonly class Trail
{
    public function __construct(
        private Breadcrumbs $breadcrumbs,
        private UrlGeneratorInterface $urls,
        private TranslatorInterface $translator,
    ) {
    }

    /** @return non-empty-list<Link> */
    public function catalog(?Category $category): array
    {
        return $this->breadcrumbs->trail($this->categories($category));
    }

    /**
     * @param list<Link> $beyond
     *
     * @return non-empty-list<Link>
     */
    public function product(Product $product, array $beyond = []): array
    {
        return $this->breadcrumbs->trail([
            ...$this->categories($product->getCategory()),
            $this->link($product->getName(), StorefrontController::PRODUCT, $product->getId()),
            ...$beyond,
        ]);
    }

    /** @return list<Link> */
    private function categories(?Category $category): array
    {
        $links = [$this->link($this->translator->trans('shop.storefront.title'), StorefrontController::PAGE)];
        foreach ($category?->path() ?? [] as $step) {
            $links[] = $this->link($step->getName(), StorefrontController::CATEGORY, $step->getId());
        }

        return $links;
    }

    /** @return Link */
    private function link(string $name, string $route, ?int $id = null): array
    {
        return ['name' => $name, 'url' => $this->urls->generate($route, null === $id ? [] : ['id' => $id], UrlGeneratorInterface::ABSOLUTE_URL)];
    }
}

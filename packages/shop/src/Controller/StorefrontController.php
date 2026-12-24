<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Controller;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Security\CsrfGuard;
use AdzerCMS\Core\Seo\Breadcrumbs;
use AdzerCMS\Core\Site\Hosts;
use AdzerCMS\Core\Ui\Back;
use AdzerCMS\Core\Ui\Table;
use AdzerCMS\Shop\Cart;
use AdzerCMS\Shop\Catalog\CatalogFilters;
use AdzerCMS\Shop\Catalog\CatalogPanel;
use AdzerCMS\Shop\Categories;
use AdzerCMS\Shop\Entity\Category;
use AdzerCMS\Shop\Entity\Product;
use AdzerCMS\Shop\Products;
use AdzerCMS\Shop\Sale\Offers;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

use function Symfony\Component\Translation\t;

/** @phpstan-import-type Link from Breadcrumbs */
#[Route('/shop', defaults: [Hosts::ROLE => Hosts::SITE])]
final class StorefrontController extends AbstractController
{
    public const PAGE = 'shop';
    public const CATEGORY = 'shop_category';
    public const PRODUCT = 'shop_product';
    public const SIZE = 24;
    private const CARD = 'card';

    public function __construct(
        private readonly Categories $categories,
        private readonly Products $products,
        private readonly CatalogFilters $filters,
        private readonly Cart $cart,
        private readonly Offers $offers,
        private readonly Breadcrumbs $breadcrumbs,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('', name: self::PAGE, methods: ['GET'])]
    public function shop(Request $request): Response
    {
        return $this->catalog($request, null);
    }

    #[Route('/category/{id}', name: self::CATEGORY, requirements: ['id' => '\d+'], methods: ['GET'])]
    public function category(int $id, Request $request): Response
    {
        return $this->catalog($request, $id);
    }

    #[Route('/{id}', name: self::PRODUCT, requirements: ['id' => '\d+'], methods: ['GET'])]
    public function product(int $id): Response
    {
        $product = $this->products->active([$id])[0] ?? throw $this->createNotFoundException();

        return $this->render('@Shop/product.html.twig', ['product' => $product, 'offers' => $this->offers->of($product), 'trail' => $this->trail($product->getCategory(), $product)]);
    }

    #[Route('/cart', name: 'shop_cart_add', defaults: [CsrfGuard::OWN => true], methods: ['POST'])]
    public function add(Request $request): Response
    {
        $input = $request->request;
        $line = $this->cart->add($input->getInt('product'), $input->has('variant') ? $input->getInt('variant') : null, $input->getString('quantity', '1'));
        $this->addFlash(...$line instanceof Refusal ? ['error', $line->reason] : ['success', t('shop.flash.added', ['name' => $line->offer->name()])]);

        $back = Back::of($request, $this->generateUrl(self::PAGE));

        return $this->redirect($input->has(self::CARD) ? $back.'#product-'.$input->getInt('product') : $back, Response::HTTP_SEE_OTHER);
    }

    #[Route('/cart/line', name: 'shop_cart_change', defaults: [CsrfGuard::OWN => true], methods: ['POST'])]
    public function change(Request $request): Response
    {
        $input = $request->request;
        $line = $this->cart->change($input->getString('line'), $input->getString('quantity'), $input->has('variant') ? $input->getInt('variant') : null);
        if (null !== $line) {
            $this->addFlash(...match (true) {
                $line instanceof Refusal => ['error', $line->reason],
                0 === $line->quantity => ['success', t('shop.flash.removed', ['name' => $line->offer->name()])],
                default => ['success', t('shop.flash.changed', ['name' => $line->offer->name(), 'quantity' => $line->quantity])],
            });
        }

        return $this->redirect(Back::of($request, $this->generateUrl(CheckoutController::CART)), Response::HTTP_SEE_OTHER);
    }

    private function catalog(Request $request, ?int $id): Response
    {
        $route = null === $id ? self::PAGE : self::CATEGORY;
        $shown = $this->categories->showcase();
        $category = null === $id ? null : $shown[$id] ?? throw $this->createNotFoundException();
        $nested = $this->categories->nested($shown, $category);
        $tops = null === $category ? $nested : $this->categories->nested($shown, null);
        $kept = $this->filters->accept($request->query->all(), [(int) $id => $category] + $nested + $tops);
        $values = $kept[(int) $id];

        $table = Table::of($request, $route, [], '', sticky: ['id' => $id] + $values, size: self::SIZE);
        $groups = $this->products->catalog($table, $category, null === $category ? null : array_keys(array_filter($shown, static fn (Category $nested): bool => $nested->within($category))), $values);
        if ([] === $groups && $table->page > 1) {
            throw $this->createNotFoundException();
        }

        $panels = $this->filters->panels($category, $values);
        $conditions = [];
        foreach ($panels as $key => $panel) {
            foreach ($panel->conditions as $condition) {
                $conditions[] = ['label' => $condition->label, 'url' => $this->generateUrl($route, ['id' => $id, $key => $condition->rest] + $values)];
            }
        }

        $response = $this->render('@Shop/shop.html.twig', [
            'title' => array_find($panels, static fn (CatalogPanel $panel): bool => null !== $panel->title)?->title,
            'category' => $category,
            'categories' => array_values($nested),
            'tops' => array_values($tops),
            'kept' => $kept,
            'panels' => $panels,
            'conditions' => $conditions,
            'narrowed' => [] !== $values,
            'groups' => $groups,
            'products' => array_merge(...array_column($groups, 'products')),
            'table' => $table,
            'trail' => $this->trail($category),
        ]);
        if ([] !== $panels && $table->id === $request->headers->get('HX-Target')) {
            $response->headers->set('HX-Push-Url', $this->generateUrl($route, ($table->page > 1 ? ['page' => $table->page] : []) + $table->params()));
        }

        return $response;
    }

    /** @return non-empty-list<Link> */
    private function trail(?Category $category, ?Product $product = null): array
    {
        $links = [['name' => $this->translator->trans('shop.storefront.title'), 'url' => $this->generateUrl(self::PAGE, referenceType: UrlGeneratorInterface::ABSOLUTE_URL)]];
        foreach ($category?->path() ?? [] as $step) {
            $links[] = ['name' => $step->getName(), 'url' => $this->generateUrl(self::CATEGORY, ['id' => $step->getId()], UrlGeneratorInterface::ABSOLUTE_URL)];
        }
        if (null !== $product) {
            $links[] = ['name' => $product->getName(), 'url' => $this->generateUrl(self::PRODUCT, ['id' => $product->getId()], UrlGeneratorInterface::ABSOLUTE_URL)];
        }

        return $this->breadcrumbs->trail($links);
    }
}

<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Controller\Admin;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Site\RecordLanguages;
use AdzerCMS\Core\Ui\Back;
use AdzerCMS\Core\Ui\Column;
use AdzerCMS\Core\Ui\Filter;
use AdzerCMS\Core\Ui\Fragment;
use AdzerCMS\Core\Ui\Order;
use AdzerCMS\Core\Ui\Table;
use AdzerCMS\Shop\Categories;
use AdzerCMS\Shop\Entity\Category;
use AdzerCMS\Shop\Entity\Product;
use AdzerCMS\Shop\Form\ProductEditor;
use AdzerCMS\Shop\Form\ProductForm;
use AdzerCMS\Shop\Form\ProductSections;
use AdzerCMS\Shop\Form\ProductText;
use AdzerCMS\Shop\Form\ProductTexts;
use AdzerCMS\Shop\Place\ProductTabs;
use AdzerCMS\Shop\Place\RemovedTab;
use AdzerCMS\Shop\Products;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\EnumRequirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

use function Symfony\Component\Translation\t;

#[Route('/admin/shop/products')]
#[IsGranted(Role::ADMIN)]
final class ProductController extends AbstractController
{
    public const PRODUCT = 'admin_shop_product';

    private const LIST = ProductTabs::PRODUCTS;

    public function __construct(
        private readonly Products $products,
        private readonly Categories $categories,
        private readonly ProductEditor $editor,
        private readonly ProductSections $sections,
        private readonly ProductTabs $tabs,
        private readonly RecordLanguages $languages,
        private readonly ProductTexts $texts,
    ) {
    }

    #[Route('', name: self::LIST, methods: ['GET'])]
    public function index(Request $request): Response
    {
        $tab = $request->query->getString(ProductTabs::TAB);
        $fragment = '' === $tab ? null : $this->tabs->fragment($tab, $request) ?? throw $this->createNotFoundException();
        if (null !== $fragment) {
            return $request->headers->has('HX-Request')
                ? $this->render($fragment['template'], $fragment['context'])
                : $this->render('@Shop/admin/tab.html.twig', ['tab' => $tab, 'fragment' => $fragment]);
        }

        $table = Table::of($request, self::LIST, [
            Column::plain('photo', t('shop.column.photo')),
            Column::of('name', t('shop.column.name'), 'p.name'),
            Column::of('category', t('shop.column.category'), 'c.name')->aside(),
            Column::of('price', t('shop.column.price'), 'p.lowest'),
            Column::plain('actions'),
        ], 'name', order: Order::of('admin_shop_products_order', 'c.position', 'c.id', 'p.position'), filters: [
            Filter::select(Products::CATEGORY, t('shop.filter.category'), $this->categories->titles()),
            Filter::select(Products::STATE, t('shop.filter.state'), [Products::ACTIVE => t('shop.filter.active'), Products::INACTIVE => t('shop.filter.inactive')]),
        ], creation: [['route' => 'admin_shop_product_new', 'params' => [], 'label' => t('shop.product.add')]]);

        return $this->render($request->headers->has('HX-Request') ? '@Shop/admin/_products.html.twig' : '@Shop/admin/products.html.twig', ['table' => $table, 'rows' => $this->products->listing($table)]);
    }

    #[Route('/order', name: 'admin_shop_products_order', methods: ['POST'])]
    public function order(Request $request): Response
    {
        $this->editor->arrange(Order::moved($request));

        return $this->index($request);
    }

    #[Route('/new', name: 'admin_shop_product_new', methods: ['GET', 'POST'])]
    public function create(Request $request): Response
    {
        $input = $request->request;
        $refusals = [];
        if ($request->isMethod('POST')) {
            $created = $this->editor->create($this->chosen($request), trim($input->getString('name')), $input->getString('price'));
            if ($created instanceof Product) {
                $this->addFlash('success', t('shop.flash.product_added', ['name' => $created->getName()]));

                return Fragment::go($this->generateUrl(self::PRODUCT, ['id' => $created->getId()]));
            }
            $refusals = $created;
        }

        return $this->render('@Shop/admin/_new_product.html.twig', ['categories' => $this->categories->all(), 'input' => $input->all(), 'refusals' => $refusals]);
    }

    #[Route('/{id}', name: self::PRODUCT, requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function show(Product $product, Request $request): Response
    {
        if (null !== $product->getRemoved()) {
            $this->addFlash('error', t('shop.refusal.product_removed', ['name' => $product->getName()]));

            return $this->redirectToRoute(self::LIST, [ProductTabs::TAB => RemovedTab::KEY], Response::HTTP_SEE_OTHER);
        }

        if (!$request->isMethod('POST')) {
            return $this->page(ProductForm::stored($product), []);
        }

        $form = ProductForm::sent($product, $this->chosen($request), $request, $this->languages);
        $refusals = $this->editor->save($form);
        if ([] !== $refusals) {
            return $this->page($form, $refusals);
        }
        $this->addFlash('success', t('shop.flash.product_saved', ['name' => $product->getName()]));

        return $this->redirectToRoute(self::PRODUCT, ['id' => $product->getId()], Response::HTTP_SEE_OTHER);
    }

    #[Route('/{id}/sections', name: 'admin_shop_product_sections', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function sections(Product $product, Request $request): Response
    {
        return $this->render('@Shop/admin/_sections.html.twig', ['panels' => $this->sections->panels(ProductForm::sent($product, $this->chosen($request), $request, $this->languages)), 'refusals' => []]);
    }

    #[Route('/{id}/text/{text}', name: 'admin_shop_product_text', requirements: ['id' => '\d+', 'text' => new EnumRequirement(ProductText::class)], methods: ['POST'])]
    public function text(Product $product, ProductText $text, Request $request): Response
    {
        $language = $request->query->getString('language');
        $composer = $this->texts->composer();
        if (null === $composer || ('' !== $language && !isset($this->languages->offered()[$language]))) {
            throw $this->createNotFoundException();
        }

        $form = ProductForm::sent($product, $this->chosen($request), $request, $this->languages);
        $composed = $this->texts->compose($composer, $form, $text, $language ?: null);
        $value = $text->of($form);
        $translations = $form->translations;
        $refusals = [];
        if ($composed instanceof Refusal) {
            $refusals[('' === $language ? '' : RecordLanguages::FIELD.'.'.$language.'.').$text->value] = $composed;
        } elseif ('' === $language) {
            $value = $composed;
        } else {
            $translations[$language][$text->value] = $composed;
        }

        return $this->render('@Shop/admin/_text.html.twig', ['product' => $product, 'text' => $text, 'value' => $value, 'translations' => $translations, 'refusals' => $refusals, 'composed' => true]);
    }

    #[Route('/{id}/drop', name: 'admin_shop_product_drop', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function drop(Product $product, Request $request): Response
    {
        $this->editor->remove($product);
        $this->addFlash('success', t('shop.flash.product_dropped', ['name' => $product->getName()]));

        return $this->redirect(Back::of($request, $this->generateUrl(self::LIST)));
    }

    #[Route('/{id}/restore', name: 'admin_shop_product_restore', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function restore(Product $product): Response
    {
        $this->editor->restore($product);
        $this->addFlash('success', t('shop.flash.product_restored', ['name' => $product->getName()]));

        return $this->redirectToRoute(self::PRODUCT, ['id' => $product->getId()], Response::HTTP_SEE_OTHER);
    }

    #[Route('/{id}/purge', name: 'admin_shop_product_purge', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function purge(Product $product, Request $request): Response
    {
        $name = $product->getName();
        $refusal = $this->editor->purge($product);
        $this->addFlash(null === $refusal ? 'success' : 'error', $refusal->reason ?? t('shop.flash.product_purged', ['name' => $name]));
        $list = $this->generateUrl(self::LIST);

        return $this->redirect($this->products->removed() > 0 ? Back::of($request, $list) : $list);
    }

    /** @param array<string, array<string, Refusal>> $refusals */
    private function page(ProductForm $form, array $refusals): Response
    {
        return $this->render('@Shop/admin/product.html.twig', [
            'product' => $form->product,
            'categories' => $this->categories->all(),
            'form' => $form,
            'stored' => $this->editor->stored($form->product),
            'panels' => $this->sections->panels($form),
            'composed' => null !== $this->texts->composer(),
            'refusals' => $refusals,
        ], new Response(status: [] === $refusals ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY));
    }

    private function chosen(Request $request): ?Category
    {
        $chosen = $request->request->getString('category');

        return array_find($this->categories->all(), static fn (Category $category): bool => (string) $category->getId() === $chosen);
    }
}

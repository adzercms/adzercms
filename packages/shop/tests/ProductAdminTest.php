<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Tests;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Photo\Photos;
use AdzerCMS\Core\Ui\Back;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Core\Ui\Order;
use AdzerCMS\Core\Ui\StaleGuard;
use AdzerCMS\Core\Upload\Uploads;
use AdzerCMS\Shop\Categories;
use AdzerCMS\Shop\Entity\Category;
use AdzerCMS\Shop\Entity\Parcel;
use AdzerCMS\Shop\Entity\Photo;
use AdzerCMS\Shop\Entity\Product;
use AdzerCMS\Shop\Form\ProductEditor;
use AdzerCMS\Shop\Form\ProductForm;
use AdzerCMS\Shop\Place\RemovedTab;
use AdzerCMS\Shop\Tests\Fixture\Shelves;
use AdzerCMS\Shop\Tests\Fixture\Weights;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\DomCrawler\Crawler;

use function Symfony\Component\Translation\t;

final class ProductAdminTest extends ShopTestCase
{
    private const LIST = '/admin/shop/products';
    private const REMOVED = self::LIST.'?tab='.RemovedTab::KEY;
    private const CATEGORIES = '/admin/shop/categories';

    private Category $mugs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->signInOwner();
        $this->mugs = $this->category('Кружки');
    }

    #[Group('ACMS-SHOP-0003')]
    #[Group('ACMS-SHOP-0004')]
    #[Group('ACMS-SHOP-0085')]
    #[Group('ACMS-US-0043')]
    public function testOwnerKeepsProductWithPriceOrVariants(): void
    {
        $this->post(self::LIST.'/new', ['category' => (string) $this->mugs->getId(), 'name' => 'Кружка', 'price' => '300']);
        $product = $this->only();
        self::assertResponseHeaderSame('HX-Redirect', self::LIST.'/'.$product->getId());
        self::assertSame(['300.00', false], [$product->getPrice(), $product->isActive()]);

        $this->edit(self::LIST.'/'.$product->getId(), $this->fields(['variants' => [
            ['name' => '250 мл', 'price' => '450'],
            ['name' => '', 'price' => ''],
            ['name' => '400 мл', 'price' => '590,50'],
        ]]));
        self::assertResponseRedirects(self::LIST.'/'.$product->getId(), 303);
        $product = $this->only();
        self::assertTrue($product->isActive());
        self::assertNull($product->getPrice());
        self::assertSame([['250 мл', '450.00'], ['400 мл', '590.50']], self::variants($product));

        $listing = $this->client->request('GET', self::LIST);
        self::assertSame(self::phrase('shop.price.from')."\u{a0}".self::phrase(Money::rubles('450')), trim(self::cell($listing, 'Кружка', self::phrase('shop.column.price'))->text()));

        $kept = $product->getVariants()[1];
        $this->edit(self::LIST.'/'.$product->getId(), $this->fields(['variants' => [
            ['id' => (string) $kept->getId(), 'name' => '400 мл', 'price' => '600'],
        ]]));
        $product = $this->only();
        self::assertSame([['400 мл', '600.00']], self::variants($product));
        self::assertSame('600.00', $product->lowest());
        self::assertSame($kept->getId(), $product->getVariants()[0]->getId(), 'a kept variant keeps its id for the carts holding it');

        $this->edit(self::LIST.'/'.$product->getId(), $this->fields(['price' => '500', 'variants' => []]));
        $product = $this->only();
        self::assertSame('500.00', $product->getPrice());
        self::assertSame([], self::variants($product));
        self::assertSame(self::phrase(Money::rubles('500')), trim(self::cell($this->arrive(self::LIST), 'Кружка', self::phrase('shop.column.price'))->text()));
    }

    #[Group('ACMS-SHOP-0317')]
    #[Group('ACMS-SHOP-0318')]
    #[Group('ACMS-US-0043')]
    public function testOwnerKeepsBrandBarcodeAndParcel(): void
    {
        $address = self::LIST.'/'.$this->product($this->mugs, 'Кружка', '100')->getId();
        $parcel = ['weight' => '0,35', 'length' => '12.51', 'width' => '10', 'height' => '9'];
        $typed = static fn (Crawler $page, string $name): ?string => $page->filter('input[name="'.$name.'"]')->attr('value');

        $this->edit($address, $this->fields(['brand' => ' Гжель ', 'barcode' => '4 006381 333931', 'parcel' => $parcel]));
        self::assertResponseRedirects($address, 303);
        $page = $this->arrive($address);
        self::assertSame(
            ['Гжель', '4006381333931', '0.35', '12.6', '10', '9'],
            array_map(static fn (string $name): ?string => $typed($page, $name), ['brand', 'barcode', 'parcel[weight]', 'parcel[length]', 'parcel[width]', 'parcel[height]']),
        );

        $this->edit($address, $this->fields(['price' => '', 'barcode' => '4006381333931', 'parcel' => $parcel, 'variants' => [
            ['name' => '250 мл', 'price' => '450', 'barcode' => '96385074'],
            ['name' => '400 мл', 'price' => '590', 'parcel' => ['weight' => '0.5'] + $parcel],
        ]]));
        self::assertNull($this->only()->getBarcode(), 'a product with variants has no barcode of its own');
        $page = $this->arrive($address);
        self::assertSame(['96385074', '', '0.5'], [$typed($page, 'variants[0][barcode]'), $typed($page, 'variants[0][parcel][weight]'), $typed($page, 'variants[1][parcel][weight]')]);
        self::assertSame('0.35', $page->filter('input[name="variants[0][parcel][weight]"]')->attr('placeholder'), 'a variant shows the parcel it takes from the product');

        $this->edit($address, $this->fields());
        self::assertNull($this->only()->getParcel());
    }

    /** @param array<string, mixed> $override */
    #[DataProvider('refusals')]
    #[Group('ACMS-SHOP-0108')]
    #[Group('ACMS-US-0043')]
    public function testRefusalStaysAtItsField(array $override, string $reason, int $limit = 64): void
    {
        $product = $this->product($this->mugs, 'Прежняя', '100');

        $page = $this->edit(self::LIST.'/'.$product->getId(), $this->fields($override));

        self::assertResponseStatusCodeSame(422);
        self::assertSame([self::phrase($reason, ['limit' => $limit])], $page->filter('.field-refusal')->each(static fn (Crawler $refusal): string => trim($refusal->text())));
        self::assertSame('Кружка', $page->filter('input[name="name"]')->attr('value'));
        self::assertSame('Прежняя', $this->only()->getName());
    }

    #[Group('ACMS-SHOP-0108')]
    #[Group('ACMS-US-0043')]
    public function testRefusalOfNewProductStaysInDialog(): void
    {
        $dialog = $this->post(self::LIST.'/new', ['category' => (string) $this->mugs->getId(), 'name' => 'Кружка', 'price' => '']);

        self::assertSame(self::phrase('shop.refusal.price'), trim($dialog->filter('.field-refusal')->text()));
        self::assertSame(0, $this->em->getRepository(Product::class)->count());
    }

    #[Group('ACMS-SHOP-0003')]
    #[Group('ACMS-SHOP-0108')]
    public function testModuleAddsActiveProductWithoutDialog(): void
    {
        $this->product($this->mugs, 'Первая', '100', position: 1);
        $rows = [['id' => '', 'name' => 'S', 'price' => '100'], ['id' => '', 'name' => 'L', 'price' => '90']];

        self::assertSame([], self::service(ProductEditor::class)->save(new ProductForm(new Product($this->mugs, 'Кружка'), $this->mugs, 'Кружка', '', '', $rows, true)));

        $listed = $this->em->getRepository(Product::class)->findBy([], ['position' => 'DESC']);
        self::assertSame(['Кружка', 'Первая'], array_map(static fn (Product $product): string => $product->getName(), $listed));
        self::assertSame([true, '90.00'], [$listed[0]->isActive(), $listed[0]->lowest()]);
    }

    #[Group('ACMS-SHOP-0083')]
    #[Group('ACMS-SHOP-0110')]
    public function testModuleSectionIsPartOfProductForm(): void
    {
        $plates = $this->category('Тарелки', 2);
        $product = $this->product($this->mugs, 'Кружка', null, ['S' => '100', 'L' => '200']);
        [$small, $large] = $product->getVariants();
        $address = self::LIST.'/'.$product->getId();
        $weights = self::service(Weights::class);
        $weights->ready = true;

        $page = $this->arrive($address);
        self::assertSame(Weights::TITLE, $page->filter('#product-sections h3')->text());
        self::assertSame('stored', $page->filter('#product-sections input')->attr('value'));
        self::assertSame('not '.Uploads::FIELD.'[]', $page->filter('select[name="category"]')->attr('hx-params'), 'the redraw takes no uploaded file from the form');
        self::assertCount(1 + 5, $page->filter('input[name="weights[all]"]'), 'a row of the module goes with the kept variants and with the blank ones');

        $sent = $this->fields(['price' => '', 'weights' => ['all' => '3', 'variants' => [4 => 'heavy', 1 => 'light']], 'variants' => [
            0 => ['id' => (string) $small->getId(), 'name' => '', 'price' => ''],
            1 => ['id' => (string) $large->getId(), 'name' => 'L', 'price' => '200'],
            4 => ['name' => 'XL', 'price' => '300'],
        ]]);
        $section = $this->post($address.'/sections', ['category' => (string) $plates->getId()] + $sent);
        self::assertSame(['Тарелки', '3'], [$section->filter('input')->attr('placeholder'), $section->filter('input')->attr('value')]);

        $page = $this->edit($address, ['weights' => ['all' => '']] + $sent);
        self::assertResponseStatusCodeSame(422);
        self::assertSame([], $weights->saved);
        self::assertCount(2, $this->only()->getVariants(), 'a refusal of the module keeps the product as it was');
        self::assertSame(self::phrase('shop.product.refused'), trim($page->filter('.flash-error')->text()));

        $this->edit($address, $sent);
        self::assertResponseRedirects($address, 303);
        $new = $this->only()->getVariants()[1];
        self::assertSame([$large->getId().' L' => 'light', $new->getId().' XL' => 'heavy'], $weights->saved);
    }

    #[Group('ACMS-UI-0221')]
    #[Group('ACMS-SHOP-0083')]
    #[Group('ACMS-US-0043')]
    public function testFormOpenedBeforeAnotherEditIsRefused(): void
    {
        $product = $this->product($this->mugs, 'Кружка', '450');
        $second = $this->product($this->mugs, 'Блюдце', '100', position: 2);
        $address = self::LIST.'/'.$product->getId();
        $named = fn (): ?string => $this->em->getRepository(Product::class)->findOneBy(['position' => 1])?->getName();
        $stale = $this->openedAt($address);
        $this->edit($address, $this->fields(['name' => 'Чашка']));

        $page = $this->post($address, $this->fields(['name' => 'Кружка синяя']) + $stale);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([self::phrase('core.form.stale'), $address], [trim($page->filter('.flash-error')->text()), $page->filter('.flash-error a')->attr('href')]);
        self::assertSame('Кружка синяя', $page->filter('input[name="name"]')->attr('value'));
        self::assertSame('Чашка', $named());

        $stale = $this->openedAt($address);
        self::service(Weights::class)->saved = ['all' => 'heavy'];
        $this->post($address, $this->fields() + $stale);
        self::assertResponseStatusCodeSame(422, 'the section of a module is changed');

        $opened = $this->openedAt($address);
        $this->post(self::LIST.'/order', [Order::FIELD => [(string) $second->getId(), (string) $product->getId()]]);
        $this->post($address, $this->fields() + $opened);
        self::assertResponseRedirects($address, 303, 'the order of the listing is not in the form');
    }

    #[Group('ACMS-UI-0221')]
    #[Group('ACMS-US-0043')]
    public function testCategoryFormOpenedBeforeAnotherEditIsRefused(): void
    {
        $address = self::CATEGORIES.'/'.$this->mugs->getId();
        $stale = $this->openedAt($address);
        $this->edit($address, ['name' => 'Чашки', 'parent' => '']);

        $dialog = $this->post($address, ['name' => 'Стаканы', 'parent' => ''] + $stale);

        self::assertSame(self::phrase('core.form.stale'), trim($dialog->filter('.flash-error')->text()));
        self::assertSame('Стаканы', $dialog->filter('input[name="name"]')->attr('value'));
        self::assertSame(['Чашки'], $this->titles());
    }

    #[Group('ACMS-US-0043')]
    public function testListingIsNarrowedByActivity(): void
    {
        $this->product($this->mugs, 'На сайте', '100');
        $this->product($this->mugs, 'Снята', '100', active: false);
        $named = fn (string $state): array => self::named($this->arrive(self::LIST.'?state='.$state));

        self::assertSame(['Снята'], $named('inactive'));
        self::assertSame(['На сайте'], $named('active'));
        self::assertCount(2, $named(''));
        self::assertStringContainsString(self::phrase('shop.product.inactive'), self::cell($this->arrive(self::LIST), 'Снята', self::phrase('shop.column.name'))->text());
        self::assertStringNotContainsString(self::phrase('shop.product.inactive'), self::cell($this->arrive(self::LIST), 'На сайте', self::phrase('shop.column.name'))->text());
    }

    #[Group('ACMS-SHOP-0109')]
    public function testModuleNotesRowsOfListingByOneCall(): void
    {
        $this->product($this->mugs, 'Кружка', '100', position: 1);
        $this->product($this->mugs, 'Чашка', '100', position: 2);
        $weights = self::service(Weights::class);
        $weights->ready = true;

        $listing = $this->arrive(self::LIST);

        self::assertSame([2], $weights->asked);
        self::assertStringContainsString(Weights::NOTE, self::cell($listing, 'Кружка', self::phrase('shop.column.name'))->text());
        self::assertStringNotContainsString(Weights::NOTE, self::cell($listing, 'Чашка', self::phrase('shop.column.name'))->text());
    }

    #[Group('ACMS-SHOP-0111')]
    public function testModuleTabStandsInProductSection(): void
    {
        self::service(Weights::class)->ready = true;

        $page = $this->arrive(self::LIST.'?tab='.Weights::KEY);

        self::assertSame(
            [[self::phrase('shop.tab.products').' 0', self::LIST], [self::phrase('shop.tab.categories').' 1', self::CATEGORIES], [Weights::TITLE.' 7', self::LIST.'?tab='.Weights::KEY]],
            $page->filter('nav.tabs a')->each(static fn (Crawler $tab): array => [$tab->text(), $tab->attr('href')]),
        );
        self::assertSame(Weights::TITLE.' 7', $page->filter('nav.tabs a.active')->text());
        self::assertSame('tab', $page->filter('input[name="part"]')->attr('value'));
    }

    /** @return iterable<string, array{0: array<string, mixed>, 1: string, 2?: int}> */
    public static function refusals(): iterable
    {
        yield 'without price and variants' => [['price' => ''], 'shop.refusal.unpriced'];
        yield 'negative price' => [['price' => '-5'], 'shop.refusal.price'];
        yield 'variant without price' => [['price' => '', 'variants' => [['name' => 'XL', 'price' => '']]], 'shop.refusal.variant'];
        yield 'variant without name' => [['price' => '', 'variants' => [['name' => '', 'price' => '100']]], 'shop.refusal.variant'];
        yield 'long brand' => [['brand' => str_repeat('Г', Product::BRAND + 1)], 'shop.refusal.brand', Product::BRAND];
        yield 'barcode with a wrong digit' => [['barcode' => '4006381333932'], 'shop.refusal.barcode'];
        yield 'parcel without a height' => [['parcel' => ['weight' => '1', 'length' => '10', 'width' => '10']], 'shop.refusal.parcel', Parcel::LIMIT];
        yield 'parcel of a variant beyond the limit' => [
            ['price' => '', 'variants' => [['name' => 'XL', 'price' => '100', 'parcel' => ['weight' => '1', 'length' => '10', 'width' => '10', 'height' => (string) (Parcel::LIMIT + 1)]]]],
            'shop.refusal.parcel',
            Parcel::LIMIT,
        ];
    }

    #[Group('ACMS-SHOP-0005')]
    #[Group('ACMS-CORE-0983')]
    #[Group('ACMS-US-0043')]
    public function testPhotosAreWebpInOrderOfOwnerAndLeaveWithProduct(): void
    {
        $address = self::LIST.'/'.$this->product($this->mugs, 'Кружка', '450')->getId();
        $this->edit($address, $this->fields(), ['added' => [$this->picture('front.png'), $this->picture('side.png')]]);
        $product = $this->only();
        $photos = $product->getPhotos();
        self::assertCount(2, $photos);
        self::assertSame($photos[0]->getFile(), $product->photo());
        $paths = array_map(fn ($photo): string => (string) self::service(Photos::class)->path(Photo::PLACE, $photo->getFile()), $photos);
        self::assertSame(['image/webp', 'image/webp'], array_map(mime_content_type(...), $paths));

        $this->client->request('GET', '/shop/photo/'.$photos[0]->getFile());
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Cache-Control', 'immutable, max-age=31536000, public');
        $this->client->request('GET', '/shop/photo/'.$photos[0]->getFile(), server: ['HTTP_IF_NONE_MATCH' => (string) $this->client->getResponse()->headers->get('ETag')]);
        self::assertResponseStatusCodeSame(304);

        $this->edit($address, $this->fields(['photos' => [$photos[1]->getFile(), $photos[0]->getFile()]]));
        self::assertSame($photos[1]->getFile(), $this->only()->photo());

        $this->edit($address, $this->fields(['photos' => [$photos[1]->getFile()]]));
        self::assertFileDoesNotExist($paths[0]);
        self::assertSame($photos[1]->getFile(), $this->only()->photo());

        $this->post($address.'/drop');
        self::assertFileExists($paths[1]);
        $this->post($address.'/purge');
        self::assertFileDoesNotExist($paths[1]);
        self::assertSame(0, $this->em->getRepository(Product::class)->count());
    }

    #[Group('ACMS-SHOP-0336')]
    #[Group('ACMS-US-0043')]
    public function testRemovedProductComesBackInactiveFromItsTab(): void
    {
        $this->product($this->mugs, 'Чашка');
        $mug = self::LIST.'/'.$this->product($this->mugs, 'Кружка', null, ['250 мл' => '450'])->getId();
        $opened = $this->openedAt($mug);
        $this->post($mug.'/drop');

        $products = $this->client->followRedirect();
        self::assertSame(self::phrase('shop.flash.product_dropped', ['name' => 'Кружка']), self::toast($products, 'success'));
        self::assertSame(['Чашка'], self::named($products));
        self::assertSame([self::phrase('shop.tab.products').' 1', self::phrase('shop.tab.categories').' 1', self::phrase('shop.tab.removed').' 1'], $products->filter('nav.tabs a')->each(static fn (Crawler $tab): string => $tab->text()));
        self::assertSame('1', self::cell($this->arrive(self::CATEGORIES), 'Кружки', self::phrase('shop.column.products'))->text());

        $this->post($mug, $this->fields() + $opened);
        self::assertResponseRedirects(self::REMOVED, 303);
        $removed = $this->client->followRedirect();
        self::assertSame(self::phrase('shop.refusal.product_removed', ['name' => 'Кружка']), self::toast($removed, 'error'));
        self::assertSame(['Кружка'], self::named($removed));

        $this->client->submit($removed->selectButton(self::phrase('shop.product.restore'))->form());
        self::assertResponseRedirects($mug, 303);
        self::assertSame(self::phrase('shop.flash.product_restored', ['name' => 'Кружка']), self::toast($this->client->followRedirect(), 'success'));
        $this->em->clear();
        $product = $this->em->getRepository(Product::class)->findOneBy(['name' => 'Кружка']) ?? self::fail('the product is gone');
        self::assertSame([false, [['250 мл', '450.00']]], [$product->isActive(), self::variants($product)]);
        self::assertSame(['Чашка', 'Кружка'], self::named($this->arrive(self::LIST)));

        $this->post($mug.'/purge');
        self::assertSame(self::phrase('shop.refusal.product_restored', ['name' => 'Кружка']), self::toast($this->client->followRedirect(), 'error'));
        $this->client->request('GET', self::REMOVED);
        self::assertResponseStatusCodeSame(404);
    }

    #[Group('ACMS-SHOP-0336')]
    #[Group('ACMS-US-0043')]
    public function testProductOfAnOrderIsNotRemovedForGood(): void
    {
        $mug = $this->product($this->mugs, 'Кружка');
        $order = $this->sell($mug, paid: false);
        $address = self::LIST.'/'.$mug->getId();
        $this->post($address.'/drop');

        $this->post($address.'/purge', [Back::FIELD => self::REMOVED]);
        self::assertResponseRedirects(self::REMOVED);
        self::assertSame(self::phrase('shop.refusal.product_ordered', ['name' => 'Кружка']), self::toast($this->client->followRedirect(), 'error'));

        $this->reread($order)->cancel(false);
        $this->em->flush();
        $this->post($address.'/purge', [Back::FIELD => self::REMOVED]);
        self::assertResponseRedirects(self::LIST);
        self::assertSame(self::phrase('shop.flash.product_purged', ['name' => 'Кружка']), self::toast($this->client->followRedirect(), 'success'));
        self::assertSame(['Кружка', null], [$this->reread($order)->getItems()[0]->getName(), $this->reread($order)->getItems()[0]->getProduct()]);
    }

    #[Group('ACMS-SHOP-0336')]
    public function testEditMadeWhileTheProductIsRemovedIsRefused(): void
    {
        $editor = self::service(ProductEditor::class);
        $mug = $this->product($this->mugs, 'Кружка');
        $edit = ProductForm::stored($mug);
        $editor->remove($mug);

        self::assertEquals(
            [ProductEditor::OWN => [StaleGuard::FIELD => new Refusal(t('shop.refusal.product_removed', ['name' => 'Кружка']))]],
            $editor->save($edit),
        );
        self::assertFalse($this->only()->isActive());
    }

    #[Group('ACMS-SHOP-0003')]
    #[Group('ACMS-US-0043')]
    public function testProductMovedToAnotherCategoryGoesLast(): void
    {
        $plates = $this->category('Тарелки', 2);
        $this->product($plates, 'Тарелка глубокая', '700', position: 1);
        $this->product($plates, 'Тарелка плоская', '650', position: 2);
        $mug = $this->product($this->mugs, 'Кружка', '450');

        $this->edit(self::LIST.'/'.$mug->getId(), $this->fields(['category' => (string) $plates->getId()]));

        self::assertSame(['Тарелка глубокая', 'Тарелка плоская', 'Кружка'], self::named($this->arrive(self::LIST)));
    }

    #[Group('ACMS-SHOP-0002')]
    #[Group('ACMS-US-0043')]
    public function testCategoryWithProductsIsKept(): void
    {
        $mug = $this->product($this->mugs, 'Кружка', '450');
        $refused = function (): string {
            $this->post(self::CATEGORIES.'/'.$this->mugs->getId().'/drop');
            self::assertResponseRedirects(self::CATEGORIES);

            return self::toast($this->client->followRedirect(), 'error');
        };

        self::assertSame(self::phrase('shop.refusal.category_filled', ['name' => 'Кружки']), $refused());
        $this->post(self::LIST.'/'.$mug->getId().'/drop');
        self::assertSame(self::phrase('shop.refusal.category_removed', ['name' => 'Кружки']), $refused());
        self::assertSame(1, $this->em->getRepository(Category::class)->count());
    }

    #[Group('ACMS-SHOP-0002')]
    #[Group('ACMS-SHOP-0043')]
    #[Group('ACMS-US-0043')]
    public function testNestedCategoriesFollowTheirParentAndGoLastWhenMoved(): void
    {
        $plates = $this->category('Тарелки', 2);
        $deep = $this->category('Глубокие', 3, $plates);
        $flat = $this->category('Плоские', 4, $plates);

        $this->post(self::CATEGORIES.'/new', ['name' => 'Походные', 'parent' => (string) $this->mugs->getId()]);
        self::assertSame(['Кружки', 'Кружки / Походные', 'Тарелки', 'Тарелки / Глубокие', 'Тарелки / Плоские'], $this->titles());

        $this->post(self::CATEGORIES.'/order', [Order::FIELD => [(string) $flat->getId(), (string) $deep->getId()]]);
        $this->post(self::CATEGORIES.'/order', [Order::FIELD => [(string) $plates->getId(), (string) $this->mugs->getId()]]);
        self::assertSame(['Тарелки', 'Тарелки / Плоские', 'Тарелки / Глубокие', 'Кружки', 'Кружки / Походные'], $this->titles());

        $this->edit(self::CATEGORIES.'/'.$plates->getId(), ['name' => 'Блюда', 'parent' => (string) $this->mugs->getId()]);
        self::assertSame(['Кружки', 'Кружки / Походные', 'Кружки / Блюда', 'Кружки / Блюда / Плоские', 'Кружки / Блюда / Глубокие'], $this->titles());

        $this->edit(self::CATEGORIES.'/'.$deep->getId(), ['name' => 'Супницы', 'parent' => '']);
        $this->post(self::CATEGORIES.'/new', ['name' => 'Ложки', 'parent' => '']);
        self::assertSame(['Кружки', 'Кружки / Походные', 'Кружки / Блюда', 'Кружки / Блюда / Плоские', 'Супницы', 'Ложки'], $this->titles());
    }

    #[Group('ACMS-SHOP-0043')]
    #[Group('ACMS-US-0043')]
    public function testCategoryWithNestedOnesIsKeptAndDoesNotGoInsideThem(): void
    {
        $travel = $this->category('Походные', 2, $this->mugs);

        $dialog = $this->edit(self::CATEGORIES.'/'.$this->mugs->getId(), ['name' => 'Кружки', 'parent' => (string) $travel->getId()]);
        self::assertSame(self::phrase('shop.refusal.category_parent', ['name' => 'Кружки']), trim($dialog->filter('.field-refusal')->text()));

        $this->post(self::CATEGORIES.'/'.$this->mugs->getId().'/drop');
        self::assertSame(self::phrase('shop.refusal.category_nested', ['name' => 'Кружки']), self::toast($this->client->followRedirect(), 'error'));
        self::assertSame(['Кружки', 'Кружки / Походные'], $this->titles());
    }

    #[Group('ACMS-SHOP-0211')]
    #[Group('ACMS-US-0043')]
    public function testCategoryKeepsItsShortNameWithinTheLimit(): void
    {
        $address = self::CATEGORIES.'/'.$this->mugs->getId();

        $dialog = $this->edit($address, ['name' => 'Кружки походные', 'short' => str_repeat('п', Category::SHORT + 1)]);
        self::assertSame(self::phrase('shop.refusal.category_short', ['limit' => Category::SHORT]), trim($dialog->filter('.field-refusal')->text()));

        $this->edit($address, ['name' => 'Кружки походные', 'short' => ' походные ']);
        self::assertSame('походные', $this->arrive($address)->filter('input[name="short"]')->attr('value'));

        $this->edit($address, ['name' => 'Кружки походные', 'short' => '']);
        self::assertSame('Кружки походные', $this->em->find(Category::class, $this->mugs->getId())?->label());
    }

    #[Group('ACMS-SHOP-0166')]
    public function testModuleSectionIsPartOfCategoryForm(): void
    {
        $shelves = self::service(Shelves::class);
        $shelves->ready = true;
        $reasons = static fn (Crawler $dialog): array => $dialog->filter('.field-refusal')->each(static fn (Crawler $refusal): string => trim($refusal->text()));

        $dialog = $this->post(self::CATEGORIES.'/new', ['name' => '', 'parent' => (string) $this->mugs->getId(), Shelves::KEY => ['number' => 'top']]);
        self::assertSame(self::phrase('shop.refusal.category_name', ['limit' => Category::NAME]), $reasons($dialog)[0]);
        self::assertSame([Shelves::TITLE, 'top'], [$dialog->filter('h3')->text(), $dialog->filter('input[name="shelves[number]"]')->attr('value')]);
        self::assertSame((string) $this->mugs->getId(), $dialog->filter('select[name="parent"] option[selected]')->attr('value'));

        $this->post(self::CATEGORIES.'/new', ['name' => 'Походные', Shelves::KEY => ['number' => 'top']]);
        self::assertSame([], $shelves->saved);
        self::assertSame(['Кружки'], $this->titles(), 'a refusal of the module keeps the category out');

        $this->post(self::CATEGORIES.'/new', ['name' => 'Походные', Shelves::KEY => ['number' => '7']]);
        $travel = $this->em->getRepository(Category::class)->findOneBy(['name' => 'Походные']);
        self::assertSame([(int) $travel?->getId() => '7'], $shelves->saved);
        self::assertSame('7', $this->arrive(self::CATEGORIES.'/'.$travel?->getId())->filter('input[name="shelves[number]"]')->attr('value'));
    }

    #[Group('ACMS-UI-0197')]
    #[Group('ACMS-UI-0232')]
    #[Group('ACMS-UI-0233')]
    #[Group('ACMS-US-0071')]
    public function testOwnerOpensTheRecordOfTheProductAndOfTheCategoryFromTheirPages(): void
    {
        $product = $this->product($this->mugs, 'Кружка');
        $this->sell($product);
        $edit = fn (string $path): ?string => $this->arrive($path)->filter('#site-panel a[data-edit]')->attr('href');

        self::assertSame(self::LIST.'/'.$product->getId(), $edit('/shop/'.$product->getId()));
        self::assertSame('1', $this->client->getCrawler()->filter('#site-panel a[href="/admin/shop/orders"] b')->text(), 'a section carries its count');

        $address = (string) $edit('/shop/category/'.$this->mugs->getId());
        self::assertSame(self::CATEGORIES.'?record='.$this->mugs->getId(), $address);
        $window = $this->arrive($address)->filter('dialog#record[data-open]');
        self::assertSame(
            [self::CATEGORIES.'/'.$this->mugs->getId(), self::CATEGORIES],
            [$window->filter('form[hx-post]')->attr('hx-post'), $window->filter('input[name="back"]')->attr('value')],
            'the list comes with the window of the category, its form leads back to the bare list',
        );

        self::assertCount(0, $this->arrive(self::CATEGORIES.'?record=999999')->filter('dialog#record[data-open]'), 'the list of a dropped category comes without a window');
    }

    #[Group('ACMS-SHOP-0334')]
    #[Group('ACMS-US-0071')]
    public function testOwnerOpensTheRecordOfAProductFromItsCardAndFromItsPage(): void
    {
        $product = $this->product($this->mugs, 'Кружка');
        $buttons = fn (string $path): array => $this->arrive($path)->filter('.product-actions a')->each(static fn (Crawler $link): ?string => $link->attr('href'));

        self::assertSame([self::LIST.'/'.$product->getId()], $buttons('/shop'));
        self::assertSame([self::LIST.'/'.$product->getId()], $buttons('/shop/'.$product->getId()));

        $this->client->loginUser($this->record('79990000031'));
        self::assertSame([], $buttons('/shop'), 'a buyer');
    }

    /** @return list<string> */
    private function titles(): array
    {
        $this->em->clear();

        return array_map(static fn (Category $category): string => $category->title(), self::service(Categories::class)->all());
    }

    /**
     * @param array<string, mixed> $override
     *
     * @return array<string, mixed>
     */
    private function fields(array $override = []): array
    {
        return $override + [
            'category' => (string) $this->mugs->getId(),
            'name' => 'Кружка',
            'description' => 'Керамика ручной работы',
            'price' => '450',
            'variants' => [],
            'active' => '1',
        ];
    }

    private function only(): Product
    {
        $this->em->clear();
        $products = $this->em->getRepository(Product::class)->findAll();
        self::assertCount(1, $products);

        return $products[0];
    }

    /** @return list<string> */
    private static function named(Crawler $listing): array
    {
        return $listing->filter('tbody td strong')->each(static fn (Crawler $name): string => $name->text());
    }

    /** @return list<array{string, string}> */
    private static function variants(Product $product): array
    {
        return array_map(static fn ($variant): array => [$variant->getName(), $variant->getPrice()], $product->getVariants());
    }
}

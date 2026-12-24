<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Tests;

use AdzerCMS\Core\Seo\Indexing;
use AdzerCMS\Core\Site\Home;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\Queries;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Shop\Cart;
use AdzerCMS\Shop\Controller\StorefrontController;
use AdzerCMS\Shop\Entity\Category;
use AdzerCMS\Shop\Entity\Product;
use AdzerCMS\Shop\Entity\Variant;
use AdzerCMS\Shop\Place\Places;
use AdzerCMS\Shop\Products;
use AdzerCMS\Shop\Tests\Fixture\Buttons;
use AdzerCMS\Shop\Tests\Fixture\PriceLimit;
use AdzerCMS\Shop\Tests\Fixture\Weights;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class StorefrontTest extends ShopTestCase
{
    use Configuration;
    use Queries;

    private const SHOP = '/shop';
    private const CART = '/shop/cart';
    private const CHANGE = '/shop/cart/line';
    private const CART_LINK = '.site-nav a[href="/shop/cart"]';

    private Category $mugs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mugs = $this->category('Кружки');
    }

    #[Group('ACMS-SHOP-0007')]
    #[Group('ACMS-SHOP-0036')]
    #[Group('ACMS-US-0042')]
    public function testVisitorSeesActiveProductsByCategories(): void
    {
        $cups = $this->category('Чашки', 2);
        $this->category('Блюдца', 3);
        $tall = $this->product($this->mugs, 'Высокая', null, ['250 мл' => '450', '400 мл' => '590.50'], position: 2);
        $low = $this->product($this->mugs, 'Низкая', '300.50', position: 1);
        $low->show(self::file('a'));
        $this->em->flush();
        $this->product($this->mugs, 'Снятая', '100', active: false, position: 3);
        $this->product($cups, 'Чашка', '200');

        $page = $this->arrive(self::SHOP);

        self::assertSame(
            [['Кружки', self::SHOP.'/category/'.$this->mugs->getId()], ['Чашки', self::SHOP.'/category/'.$cups->getId()]],
            $page->filter('nav.tabs a')->each(static fn (Crawler $link): array => [$link->text(), $link->attr('href')]),
        );
        self::assertSame(
            [['category-'.$this->mugs->getId(), 'Кружки', ['Низкая', 'Высокая']], ['category-'.$cups->getId(), 'Чашки', ['Чашка']]],
            $page->filter('section.site-section[id]')->each(static fn (Crawler $group): array => [$group->attr('id'), $group->filter('h2')->text(), $group->filter('.offer-title')->each(static fn (Crawler $title): string => $title->text())]),
        );

        $card = $page->filter('#product-'.$low->getId());
        self::assertSame('/shop/photo/'.self::file('a'), $card->filter('img')->attr('src'));
        self::assertSame(self::sum('300.50'), $card->filter('.offer-price')->text());
        self::assertSame((string) $low->getId(), $card->filter('form input[name="product"]')->attr('value'));

        $card = $page->filter('#product-'.$tall->getId());
        self::assertSame(self::phrase('shop.price.from')."\u{a0}".self::sum('450'), $card->filter('.offer-price')->text());
        self::assertCount(0, $card->filter('form'));
        self::assertSame('/shop/'.$tall->getId(), $card->filter('.offer-actions a')->attr('href'));
    }

    #[Group('ACMS-SHOP-0044')]
    #[Group('ACMS-US-0042')]
    public function testCategoryPageShowsProductsOfItsBranchAndLinksNestedOnes(): void
    {
        $travel = $this->category('Походные', 2, $this->mugs);
        $steel = $this->category('Стальные', 3, $travel);
        $empty = $this->category('Пустые', 4, $this->mugs);
        $hidden = $this->category('Снятые', 5);
        $this->product($this->mugs, 'Кружка', '300');
        $this->product($steel, 'Термокружка', '900');
        $this->product($hidden, 'Снятая', '100', active: false);

        $page = $this->arrive(self::SHOP.'/category/'.$this->mugs->getId());
        self::assertSame('Кружки', $page->filter('h1')->text());
        self::assertSame([['Походные', self::SHOP.'/category/'.$travel->getId()]], $page->filter('nav.tabs a')->each(static fn (Crawler $link): array => [$link->text(), $link->attr('href')]));
        self::assertSame(['Кружка', 'Термокружка'], $page->filter('.offer-title')->each(static fn (Crawler $title): string => $title->text()));
        self::assertSame(['Стальные'], $page->filter('h2')->each(static fn (Crawler $title): string => $title->text()), 'the products of the category itself go under its page title');

        [$collection, $trail] = self::graph($this->arrive(self::SHOP.'/category/'.$steel->getId()));
        $links = array_map(static fn (Category $step): string => self::absolute('shop_category', ['id' => $step->getId()]), [$this->mugs, $travel, $steel]);
        self::assertSame(['CollectionPage', 'Стальные', $links[2]], [$collection['@type'], $collection['name'], $collection['url']]);
        self::assertSame([[2, self::absolute('shop')], [3, $links[0]], [4, $links[1]], [5, $links[2]]], self::links($trail));

        foreach ([$empty->getId(), $hidden->getId(), (int) $hidden->getId() + 1] as $id) {
            $this->client->request('GET', self::SHOP.'/category/'.$id);
            self::assertResponseStatusCodeSame(404);
        }
    }

    #[Group('ACMS-SHOP-0203')]
    #[Group('ACMS-US-0042')]
    public function testOnlyCategoryOfALevelGivesWayToNestedOnes(): void
    {
        $travel = $this->category('Походные', 2, $this->mugs);
        $steel = $this->category('Стальные', 3, $travel);
        $glass = $this->category('Стеклянные', 4, $travel);
        $this->product($steel, 'Термокружка', '900');
        $this->product($glass, 'Бокал', '400');
        $links = fn (string $address): array => $this->arrive($address)->filter('nav.tabs a')->each(static fn (Crawler $link): string => $link->text());

        self::assertSame(['Стальные', 'Стеклянные'], $links(self::SHOP));
        self::assertSame(['Стальные', 'Стеклянные'], $links(self::SHOP.'/category/'.$this->mugs->getId()));

        $this->product($this->em->find(Category::class, $this->mugs->getId()) ?? self::fail('the category is gone'), 'Кружка', '300');
        self::assertSame(['Походные'], $links(self::SHOP), 'a category with products beside its only nested one links to it');

        $this->product($this->category('Чашки', 5), 'Чашка', '200');
        self::assertSame(['Кружки', 'Чашки'], $links(self::SHOP));
    }

    #[Group('ACMS-SHOP-0211')]
    #[Group('ACMS-US-0042')]
    public function testShortNameOfACategoryIsTheLabelOfItsLinkAlone(): void
    {
        $this->mugs->change('Кружки походные', null, 'походные');
        $this->product($this->mugs, 'Кружка', '300');
        $this->product($this->category('Чашки', 2), 'Чашка', '200');

        $page = $this->arrive(self::SHOP);
        self::assertSame(['походные', 'Чашки'], $page->filter('nav.tabs a')->each(static fn (Crawler $link): string => $link->text()));

        $page = $this->arrive(self::SHOP.'/category/'.$this->mugs->getId());
        self::assertSame('Кружки походные', $page->filter('h1')->text());
        self::assertStringContainsString('Кружки походные', $page->filter('.site-crumbs')->text());
    }

    #[Group('ACMS-SHOP-0210')]
    public function testButtonsOfModulesStandInOneContainerByPriority(): void
    {
        $low = $this->product($this->mugs, 'Низкая', '300', position: 1);
        $this->product($this->mugs, 'Высокая', '500', position: 2);
        $this->product($this->category('Чашки', 2), 'Чашка', '200');
        $buttons = array_map(static fn (string $name): object => self::service(Buttons::class, $name), [Buttons::SENIOR, Buttons::JUNIOR]);

        self::assertCount(0, $this->arrive(self::SHOP)->filter('.product-actions'), 'no buttons, no container');

        foreach ($buttons as $button) {
            [$button->ready, $button->asked] = [true, []];
        }
        $page = $this->arrive(self::SHOP);
        self::assertSame([[3], [3]], array_column($buttons, 'asked'), 'a module gives the buttons of all the cards of a page by one call');
        $names = static fn (Crawler $page): array => $page->filter('.product-actions')->each(static fn (Crawler $place): array => $place->filter('input[name="part"]')->each(static fn (Crawler $part): ?string => $part->attr('value')));
        self::assertSame([[Buttons::SENIOR, Buttons::JUNIOR]], $names($page));
        self::assertCount(1, $page->filter('#product-'.$low->getId().' .product-actions'));
        self::assertSame([[Buttons::SENIOR, Buttons::JUNIOR]], $names($this->arrive(self::SHOP.'/'.$low->getId())));
    }

    #[Group('ACMS-SEO-0031')]
    #[Group('ACMS-SEO-0038')]
    #[Group('ACMS-UI-0225')]
    #[Group('ACMS-US-0071')]
    public function testShopChosenAsHomeIsDescribedAsHomeAndLeavesTheCrumbs(): void
    {
        $this->configure([Home::NAME => StorefrontController::PAGE]);
        $mug = $this->product($this->mugs, 'Кружка', '300');
        foreach (range(1, StorefrontController::SIZE) as $number) {
            $this->product($this->mugs, 'Кружка '.$number, '100', position: $number + 1);
        }

        $page = $this->arrive('/');
        self::assertSame(['CollectionPage', 'WebSite', 'Organization'], array_column(self::graph($page), '@type'));
        self::assertSame('/?page=2', $page->filter('.pager a')->last()->attr('href'));

        [, $trail] = self::graph($this->arrive('/shop/'.$mug->getId()));
        self::assertSame([[2, self::absolute('shop_category', ['id' => $this->mugs->getId()])], [3, self::absolute('shop_product', ['id' => $mug->getId()])]], self::links($trail));
    }

    #[Group('ACMS-SHOP-0007')]
    #[Group('ACMS-SHOP-0044')]
    #[Group('ACMS-US-0042')]
    public function testCatalogGoesByPages(): void
    {
        foreach (range(1, StorefrontController::SIZE + 1) as $number) {
            $this->product($this->mugs, 'Кружка '.$number, null, ['S' => '100', 'L' => '200'], position: $number);
        }

        foreach ([self::SHOP, self::SHOP.'/category/'.$this->mugs->getId()] as $address) {
            $page = $this->arrive($address);
            self::assertCount(StorefrontController::SIZE, $page->filter('.offer-title'));
            $next = $page->filter('.pager a')->last()->attr('href');
            self::assertSame($address.'?page=2', $next);

            self::assertSame(['Кружка '.(StorefrontController::SIZE + 1)], $this->arrive($next)->filter('.offer-title')->each(static fn (Crawler $title): string => $title->text()));
            $this->client->request('GET', $address.'?page=3');
            self::assertResponseStatusCodeSame(404);
        }
    }

    #[Group('ACMS-SHOP-0035')]
    public function testFirstProductsGoInOrderOfShopPageWithoutHiddenOnes(): void
    {
        $this->product($this->category('Чашки', 2), 'Чашка', '200');
        $this->product($this->mugs, 'Снятая', '100', active: false, position: 1);
        $this->product($this->mugs, 'Низкая', '300', position: 3);
        $this->product($this->mugs, 'Высокая', null, ['250 мл' => '450', '400 мл' => '590.50'], position: 2);

        self::assertSame(['Высокая', 'Низкая'], array_map(static fn (Product $product): string => $product->getName(), self::service(Products::class)->first(2)));
    }

    #[Group('ACMS-SHOP-0008')]
    #[Group('ACMS-US-0042')]
    public function testProductPageOffersVariantsWithPrices(): void
    {
        $mug = $this->product($this->mugs, 'Кружка', null, ['250 мл' => '450', '400 мл' => '590.50']);
        $mug->change($this->mugs, 'Кружка', 'Фарфор', true);
        $mug->show(self::file('a'));
        $mug->show(self::file('b'));
        $this->em->flush();

        $page = $this->arrive('/shop/'.$mug->getId());

        self::assertSame('Кружка', $page->filter('h1')->text());
        self::assertSame(['/shop/photo/'.self::file('a'), '/shop/photo/'.self::file('b')], $page->filter('.photos img')->each(static fn (Crawler $photo): ?string => $photo->attr('src')));
        self::assertSame('Фарфор', $page->filter('.page-lead')->text());
        [$small, $large] = $mug->getVariants();
        self::assertSame(
            [[(string) $small->getId(), '250 мл', self::sum('450'), true], [(string) $large->getId(), '400 мл', self::sum('590.50'), false]],
            $page->filter('fieldset.choices label')->each(static fn (Crawler $choice): array => [
                $choice->filter('input')->attr('value'),
                $choice->filter('span')->first()->text(),
                $choice->filter('.muted')->text(),
                null !== $choice->filter('input')->attr('checked'),
            ]),
        );
        self::assertSame('1', $page->filter('input[name="quantity"]')->attr('value'));
    }

    #[Group('ACMS-SHOP-0082')]
    #[Group('ACMS-SHOP-0109')]
    public function testModuleAddsItsPartsToCardsAndProductPage(): void
    {
        $low = $this->product($this->mugs, 'Низкая', '300', position: 1);
        $this->product($this->mugs, 'Высокая', '500', position: 2);
        $this->product($this->category('Чашки', 2), 'Чашка', '200');
        $weights = self::service(Weights::class);
        $weights->ready = true;

        $page = $this->arrive(self::SHOP);
        self::assertSame([3], $weights->asked, 'a module gives the parts of all the cards of a page by one call');
        self::assertSame('card', $page->filter('.offer-card input[name="part"]')->attr('value'));
        self::assertCount(1, $page->filter('input[name="part"]'));

        $parts = static fn (Crawler $page): array => $page->filter('input[name="part"]')->each(static fn (Crawler $part): ?string => $part->attr('value'));
        self::service(PriceLimit::class, PriceLimit::FIRST)->ready = true;
        $category = (int) $this->mugs->getId();
        $weights->place = Places::CATALOG_HEAD;
        self::assertSame([Places::CATALOG_HEAD.' ', 'card'], $parts($this->arrive(self::SHOP)));
        self::assertSame([Places::CATALOG_HEAD.' '.$category, 'card'], $parts($this->arrive(self::SHOP.'/category/'.$category)));
        $weights->place = Places::CATALOG;
        self::assertSame(['card'], $parts($this->arrive(self::SHOP.'?limit[sort]=cheap')), 'an order alone is not a condition');
        self::assertSame([Places::CATALOG.' '.$category, 'card'], $parts($this->arrive(self::SHOP.'/category/'.$category.'?limit[upto]=400')));
        $weights->place = Places::CART;
        self::assertSame([Places::CART.' '], $parts($this->arrive(self::SHOP.'/cart')));
        $weights->place = Places::CART_HEAD;
        self::assertSame([], $parts($this->arrive(self::SHOP.'/cart')), 'an empty cart has nothing for a module to act on');
        $this->post(self::SHOP.'/cart', ['product' => (string) $low->getId()]);
        self::assertSame([Places::CART_HEAD.' '], $parts($this->arrive(self::SHOP.'/cart')));
        foreach ([Places::PRODUCT_GALLERY, Places::PRODUCT, Places::PRODUCT_AFTER, Places::PRODUCT_BUY] as $place) {
            $weights->place = $place;
            $page = $this->arrive(self::SHOP.'/'.$low->getId());
            self::assertSame([$place.' '.$low->getId()], $parts($page));
        }
        self::assertCount(1, $page->filter('form[action="/shop/cart"] input[name="part"]'), 'the place beside the button sends the form of the product');
        $schema = self::graph($page)[0];
        self::assertSame(['Низкая', 'Низкая'], [$schema['name'], $schema['weight']], 'a module adds to the product and does not replace the properties of the shop');
    }

    #[Group('ACMS-SHOP-0008')]
    public function testHiddenOrMissingProductHasNoPage(): void
    {
        $hidden = $this->product($this->mugs, 'Снятая', '100', active: false);

        foreach ([$hidden->getId(), (int) $hidden->getId() + 1] as $id) {
            $this->client->request('GET', '/shop/'.$id);
            self::assertResponseStatusCodeSame(404);
        }
    }

    #[Group('ACMS-SHOP-0009')]
    #[Group('ACMS-SHOP-0010')]
    #[Group('ACMS-CORE-0027')]
    #[Group('ACMS-US-0042')]
    public function testAddingSumsSameLineUpToLimit(): void
    {
        $low = $this->product($this->mugs, 'Низкая', '300');
        $tall = $this->product($this->mugs, 'Высокая', null, ['250 мл' => '450', '400 мл' => '590.50']);
        $large = $tall->getVariants()[1];
        $this->arrive(self::SHOP);
        self::assertTrue($this->client->getResponse()->headers->hasCacheControlDirective('public'));

        $this->client->request('POST', self::CART, ['product' => (string) $low->getId(), 'card' => '1', 'back' => self::SHOP]);
        self::assertResponseRedirects(self::SHOP.'#product-'.$low->getId(), 303);
        $page = $this->client->followRedirect();
        self::assertSame(self::phrase('shop.flash.added', ['name' => 'Низкая']), self::toast($page, 'success'));
        self::assertSame(self::phrase('shop.cart.title').' (1)', $page->filter(self::CART_LINK)->text());

        $this->post(self::CART, ['product' => (string) $low->getId(), 'quantity' => '2', 'back' => '/shop/'.$low->getId()]);
        self::assertResponseRedirects('/shop/'.$low->getId(), 303);
        $this->post(self::CART, ['product' => (string) $tall->getId(), 'variant' => (string) $large->getId(), 'quantity' => '3']);
        self::assertResponseRedirects(self::SHOP, 303);

        self::assertSame([['Низкая', '', self::sum('300'), '3', self::sum('900')], ['Высокая', '400 мл', self::sum('590.50'), '3', self::sum('1771.50')]], $this->lines());
        self::assertSame(self::sum('2671.50'), $this->arrive(self::CART)->filter('tfoot th')->eq(1)->text());

        $this->post(self::CART, ['product' => (string) $low->getId(), 'quantity' => (string) Cart::LIMIT]);
        self::assertSame((string) Cart::LIMIT, $this->lines()[0][3]);
        self::assertSame(self::phrase('shop.cart.title').' ('.(Cart::LIMIT + 3).')', $this->arrive(self::SHOP)->filter(self::CART_LINK)->text());
    }

    #[Group('ACMS-SHOP-0009')]
    #[Group('ACMS-US-0042')]
    public function testChangingSetsQuantityAndZeroRemovesLine(): void
    {
        $low = $this->product($this->mugs, 'Низкая', '300');
        $high = $this->product($this->mugs, 'Высокая', '500');
        $this->post(self::CART, ['product' => (string) $low->getId()]);
        $this->post(self::CART, ['product' => (string) $high->getId()]);
        $this->arrive(self::CART);

        $this->post(self::CHANGE, ['line' => (string) $low->getId(), 'quantity' => '5', 'back' => self::CART]);
        self::assertResponseRedirects(self::CART, 303);
        self::assertSame(self::phrase('shop.flash.changed', ['name' => 'Низкая', 'quantity' => 5]), self::toast($this->client->followRedirect(), 'success'));

        $this->post(self::CHANGE, ['line' => (string) $high->getId(), 'quantity' => '0']);
        self::assertSame(self::phrase('shop.flash.removed', ['name' => 'Высокая']), self::toast($this->client->followRedirect(), 'success'));
        self::assertSame([['Низкая', '', self::sum('300'), '5', self::sum('1500')]], $this->lines());
    }

    #[Group('ACMS-SHOP-0320')]
    #[Group('ACMS-US-0042')]
    public function testUnselectedLineStaysOutOfTheTotalsAndOfTheRemovalAtOnce(): void
    {
        $low = $this->product($this->mugs, 'Низкая', '300');
        $tall = $this->product($this->mugs, 'Высокая', null, ['250 мл' => '450', '400 мл' => '590.50']);
        [$small, $large] = array_map(static fn (Variant $variant): string => (string) $variant->getId(), $tall->getVariants());
        $this->post(self::CART, ['product' => (string) $low->getId(), 'quantity' => '2']);
        $this->post(self::CART, ['product' => (string) $tall->getId(), 'variant' => $small]);
        $this->assertSelected(['Низкая', 'Высокая'], 3, '1050');

        $this->post(self::CHANGE, ['line' => $tall->getId().'.'.$small, 'quantity' => '1', 'selected' => '0']);
        $this->assertSelected(['Низкая'], 2, '600');
        $this->post(self::CHANGE, ['line' => $tall->getId().'.'.$small, 'quantity' => '1', 'variant' => $large]);
        $this->assertSelected(['Низкая'], 2, '600', 'another variant keeps the choice');
        $this->post(self::CART, ['product' => (string) $tall->getId(), 'variant' => $large]);
        $this->assertSelected(['Низкая', 'Высокая'], 4, '1781', 'the product added once more is wanted');

        $this->post(self::CHANGE, ['selected' => '0']);
        $this->assertSelected([], 0, '0');
        $this->post(self::CHANGE, ['selected' => '1']);
        $this->post(self::CHANGE, ['line' => (string) $low->getId(), 'quantity' => '2', 'selected' => '0']);
        $this->post(self::CHANGE, ['quantity' => '0']);
        self::assertSame(self::phrase('shop.flash.dropped', ['count' => 2]), self::toast($this->client->followRedirect(), 'success'));
        self::assertSame([['Низкая', '', self::sum('300'), '2', self::sum('600')]], $this->lines());
    }

    #[Group('ACMS-SHOP-0009')]
    #[Group('ACMS-US-0042')]
    #[DataProvider('refusedAdditions')]
    public function testAdditionIsRefusedWithReason(string $product, bool $variant, string $quantity, string $reason): void
    {
        $products = [
            'hidden' => $this->product($this->mugs, 'Снятая', '100', active: false),
            'plain' => $this->product($this->mugs, 'Низкая', '300'),
            'varied' => $this->product($this->mugs, 'Высокая', null, ['250 мл' => '450']),
        ];
        $chosen = $products[$product];

        $this->post(self::CART, ['product' => (string) $chosen->getId(), 'quantity' => $quantity, 'back' => self::SHOP] + ($variant ? ['variant' => (string) $chosen->getVariants()[0]->getId()] : []));

        self::assertSame(self::phrase($reason, ['limit' => Cart::LIMIT]), self::toast($this->client->followRedirect(), 'error'));
        self::assertSame([], $this->lines());
    }

    /** @return iterable<string, array{string, bool, string, string}> */
    public static function refusedAdditions(): iterable
    {
        yield 'hidden product' => ['hidden', false, '1', 'shop.refusal.gone'];
        yield 'variant not chosen' => ['varied', false, '1', 'shop.refusal.choose'];
        yield 'zero' => ['plain', false, '0', 'shop.refusal.quantity'];
        yield 'over the limit' => ['varied', true, (string) (Cart::LIMIT + 1), 'shop.refusal.quantity'];
        yield 'not a number' => ['plain', false, '1.5', 'shop.refusal.quantity'];
    }

    #[Group('ACMS-SHOP-0009')]
    #[Group('ACMS-US-0042')]
    public function testReadingDropsLinesOfWithdrawnProductsAndVariants(): void
    {
        $low = $this->product($this->mugs, 'Низкая', '300');
        $plain = $this->product($this->mugs, 'Простая', '200');
        $tall = $this->product($this->mugs, 'Высокая', null, ['250 мл' => '450', '400 мл' => '590.50']);
        [$small, $large] = $tall->getVariants();
        $this->post(self::CART, ['product' => (string) $low->getId()]);
        $this->post(self::CART, ['product' => (string) $plain->getId()]);
        $this->post(self::CART, ['product' => (string) $tall->getId(), 'variant' => (string) $small->getId(), 'quantity' => '2']);
        $this->post(self::CART, ['product' => (string) $tall->getId(), 'variant' => (string) $large->getId()]);

        $this->em->clear();
        $this->fresh($low)->change($this->fresh($low)->getCategory(), 'Низкая', null, false);
        $this->fresh($plain)->vary(null, [['id' => null, 'name' => 'S', 'price' => '200']]);
        $this->fresh($tall)->vary(null, [['id' => $small->getId(), 'name' => '250 мл', 'price' => '450']]);
        $this->em->flush();

        self::assertSame([['Высокая', '250 мл', self::sum('450'), '2', self::sum('900')]], $this->lines());
        self::assertSame(self::phrase('shop.cart.title').' (2)', $this->arrive(self::SHOP)->filter(self::CART_LINK)->text());
    }

    #[Group('ACMS-SHOP-0007')]
    #[Group('ACMS-SHOP-0008')]
    #[Group('ACMS-SHOP-0317')]
    #[Group('ACMS-SEO-0031')]
    #[Group('ACMS-US-0042')]
    public function testPagesDescribeProductsForSearch(): void
    {
        $name = 'Кружка "Утро" & чай';
        $low = $this->product($this->mugs, $name, '300');
        $tall = $this->product($this->mugs, 'Высокая', null, ['250 мл' => '450', '400 мл' => '590.50'], position: 2);
        $tall->show(self::file('a'));
        $tall->getVariants()[0]->pack('96385074', null);
        $low->brandAs('Гжель');
        $low->pack('4006381333931', null);
        $this->em->flush();

        [$shop, $trail] = self::graph($this->arrive(self::SHOP));
        self::assertSame('CollectionPage', $shop['@type']);
        self::assertSame([[2, self::absolute('shop')]], self::links($trail));
        self::assertSame(
            [[1, $name, self::absolute('shop_product', ['id' => $low->getId()])], [2, 'Высокая', self::absolute('shop_product', ['id' => $tall->getId()])]],
            array_map(static fn (array $element): array => [$element['position'], $element['name'], $element['url']], $shop['mainEntity']['itemListElement']),
        );

        $page = $this->arrive('/shop/'.$tall->getId());
        [$product, $trail] = self::graph($page);
        $category = self::absolute('shop_category', ['id' => $this->mugs->getId()]);
        self::assertSame([[2, self::absolute('shop')], [3, $category], [4, self::absolute('shop_product', ['id' => $tall->getId()])]], self::links($trail));
        self::assertSame(
            [[self::phrase('shop.storefront.title'), self::absolute('shop')], ['Кружки', $category], ['Высокая', null]],
            \array_slice($page->filter('.site-crumbs > *:not([aria-hidden])')->each(static fn (Crawler $link): array => [$link->text(), $link->attr('href')]), 1),
        );
        self::assertSame(['Product', 'Высокая', 'Кружки', [self::absolute('shop_photo', ['name' => self::file('a')])]], [$product['@type'], $product['name'], $product['category'], $product['image']]);
        self::assertSame($product['image'], $page->filter('meta[property="og:image"]')->extract(['content']), 'the link card shows the first photo');
        self::assertSame(
            [['250 мл', '450.00', Money::CURRENCY, '96385074'], ['400 мл', '590.50', Money::CURRENCY, null]],
            array_map(static fn (array $offer): array => [$offer['name'], $offer['price'], $offer['priceCurrency'], $offer['gtin'] ?? null], $product['offers']),
        );
        $page = $this->arrive('/shop/'.$low->getId());
        $single = self::graph($page)[0];
        self::assertSame(['Offer', '300.00'], [$single['offers']['@type'], $single['offers']['price']]);
        self::assertSame([['@type' => 'Brand', 'name' => 'Гжель'], '4006381333931'], [$single['brand'], $single['gtin']]);
        self::assertSame([$name, $name], [$page->filter('title')->text(), $page->filter('meta[property="og:title"]')->attr('content')], 'the link card takes the name as it is typed');
    }

    #[Group('ACMS-SHOP-0008')]
    #[Group('ACMS-SHOP-0044')]
    public function testSitemapListsPagesOfActiveProductsAndTheirCategories(): void
    {
        $this->configure([Indexing::NAME => '1']);
        $this->category('Пустая', 2);
        $shown = $this->product($this->mugs, 'Низкая', '300');
        $this->product($this->mugs, 'Снятая', '100', active: false);

        $this->client->request('GET', '/sitemap.xml');
        $sitemap = new \SimpleXMLElement((string) $this->client->getResponse()->getContent());
        $sitemap->registerXPathNamespace('s', 'http://www.sitemaps.org/schemas/sitemap/0.9');
        $shop = array_values(array_filter(array_map(strval(...), $sitemap->xpath('//s:loc') ?: []), static fn (string $loc): bool => str_starts_with($loc, self::absolute('shop'))));

        self::assertSame([self::absolute('shop'), self::absolute('shop_category', ['id' => $this->mugs->getId()]), self::absolute('shop_product', ['id' => $shown->getId()])], $shop);
        self::assertNotSame([], $sitemap->xpath(\sprintf('//s:url[s:loc="%s"]/s:lastmod', self::absolute('shop_product', ['id' => $shown->getId()]))));
        $this->client->request('GET', '/robots.txt');
        self::assertStringNotContainsString('Disallow: /shop/photo', (string) $this->client->getResponse()->getContent());
    }

    #[Group('ACMS-US-0042')]
    public function testShopTakesItsProductsByOneQuery(): void
    {
        $this->assertListingKeepsItsQueries(self::SHOP, function (int $from, int $to): void {
            $mugs = $this->em->find(Category::class, $this->mugs->getId()) ?? self::fail('the category is gone');
            foreach (range($from, $to) as $number) {
                $product = $this->product($mugs, 'Кружка '.$number, null, ['S' => '100', 'L' => '200'], position: $number);
                $product->show(self::file((string) $number));
            }
            $this->em->flush();
        });
    }

    private function fresh(Product $product): Product
    {
        return $this->em->find(Product::class, $product->getId()) ?? self::fail('the product is gone');
    }

    /** @return list<array{string, string, string, string, string}> */
    private function lines(): array
    {
        return $this->arrive(self::CART)->filter('tbody tr')->each(static fn (Crawler $line): array => [
            $line->filter('td a')->text(),
            $line->filter('td .muted, option[selected]')->text(''),
            $line->filter('td')->eq(1)->text(),
            (string) $line->filter('input[name="quantity"][type="number"]')->attr('value'),
            $line->filter('td')->eq(3)->text(),
        ]);
    }

    /** @param list<string> $names */
    private function assertSelected(array $names, int $count, string $sum, string $message = ''): void
    {
        $page = $this->arrive(self::CART);
        self::assertSame($names, $page->filter('tbody tr')->reduce(static fn (Crawler $line): bool => 1 === $line->filter('[name="selected"][checked]')->count())->each(static fn (Crawler $line): string => $line->filter('td a')->text()), $message);
        self::assertSame([self::phrase('shop.cart.goods', ['count' => $count]), self::sum($sum)], $page->filter('tfoot tr')->first()->filter('th')->slice(0, 2)->each(static fn (Crawler $cell): string => $cell->text()), $message);
    }

    private static function sum(string $amount): string
    {
        return self::phrase(Money::precise($amount));
    }

    /** @return list<array<string, mixed>> */
    private static function graph(Crawler $page): array
    {
        /* @var list<array<string, mixed>> */
        return json_decode($page->filter('script[type="application/ld+json"]')->text(), true, flags: \JSON_THROW_ON_ERROR)['@graph'];
    }

    /**
     * @param array<string, mixed> $trail
     *
     * @return list<array{mixed, mixed}>
     */
    private static function links(array $trail): array
    {
        self::assertSame('BreadcrumbList', $trail['@type']);

        return array_values(array_map(static fn (array $link): array => [$link['position'], $link['item']], \array_slice($trail['itemListElement'], 1)));
    }

    /** @param array<string, int|string|null> $parameters */
    private static function absolute(string $route, array $parameters = []): string
    {
        return self::service(UrlGeneratorInterface::class)->generate($route, $parameters, UrlGeneratorInterface::ABSOLUTE_URL);
    }

    private static function file(string $seed): string
    {
        return md5($seed).'.webp';
    }
}

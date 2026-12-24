<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Tests;

use AdzerCMS\Core\Seo\Indexing;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Shop\Entity\Category;
use AdzerCMS\Shop\Entity\Product;
use AdzerCMS\Shop\Sale\Offer;
use AdzerCMS\Shop\Sale\Prices;
use AdzerCMS\Shop\Sale\PriceTag;
use AdzerCMS\Shop\Sale\ShownPrices;
use AdzerCMS\Shop\Tests\Fixture\Ledger;
use AdzerCMS\Shop\Tests\Fixture\PriceLimit;
use AdzerCMS\Shop\Tests\Stand\Markdown;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\DomCrawler\Crawler;

final class PricesTest extends ShopTestCase
{
    use Configuration;

    private const PRODUCTS = '/admin/shop/products';

    private Category $goods;

    protected function setUp(): void
    {
        parent::setUp();
        $this->goods = $this->category('Товары');
    }

    #[Group('ACMS-SHOP-0243')]
    #[Group('ACMS-SHOP-0246')]
    #[Group('ACMS-US-0101')]
    public function testBuyerSeesTheDiscountedPriceNextToTheRegularOne(): void
    {
        $mug = $this->product($this->goods, 'Кружка', '300');
        $model = $this->product($this->goods, 'Модель', null, ['STL' => '1000', 'STEP' => '2500'], position: 2);
        self::markdown(Markdown::FIRST)->price = static fn (PriceTag $tag): ?string => match (true) {
            $mug->getId() === $tag->product => '270',
            $model->getVariants()[0]->getId() === $tag->variant => '900.5',
            default => null,
        };
        self::markdown(Markdown::SECOND)->price = static fn (PriceTag $tag): ?string => $mug->getId() === $tag->product ? '240' : null;

        self::assertSame([2, 0], [self::prices()->recount(), self::prices()->recount()]);
        self::assertSame(['240.00', '900.50', '900.50'], [$mug->lowest(), $model->lowest(), $model->getVariants()[0]->current()], 'the records at hand take the new prices');

        self::assertSame(
            [[self::sum('240'), self::sum('300'), '−20%'], [self::sum('900.5'), self::sum('1000'), '−10%']],
            $this->arrive('/shop')->filter('.offer-price')->each(static fn (Crawler $price): array => $price->filter('.promo-now, .promo-was, .promo-cut')->each(static fn (Crawler $part): string => $part->text())),
            'the lowest of the prices given by the modules',
        );

        self::service(PriceLimit::class, PriceLimit::FIRST)->ready = true;
        self::assertSame(['Кружка'], $this->arrive('/shop?limit[upto]=250')->filter('.offer-title')->each(static fn (Crawler $title): string => $title->text()));

        $page = $this->arrive('/shop/'.$model->getId());
        self::assertSame(
            [[self::sum('900.5'), self::sum('1000')], []],
            $page->filter('fieldset.choices label')->each(static fn (Crawler $choice): array => $choice->filter('.promo-now, .promo-was')->each(static fn (Crawler $part): string => $part->text())),
        );
        $offers = json_decode($page->filter('script[type="application/ld+json"]')->text(), true, flags: \JSON_THROW_ON_ERROR)['@graph'][0]['offers'];
        self::assertSame(
            [['900.50', ['@type' => 'UnitPriceSpecification', 'priceType' => 'https://schema.org/StrikethroughPrice', 'price' => '1000.00', 'priceCurrency' => Money::CURRENCY]], ['2500.00', null]],
            array_map(static fn (array $offer): array => [$offer['price'], $offer['priceSpecification'] ?? null], $offers),
        );

        $this->post('/shop/cart', ['product' => (string) $mug->getId(), 'quantity' => '2']);
        $row = $this->arrive('/shop/cart')->filter('tbody tr td');
        self::assertSame([self::sum('300'), self::sum('480')], [$row->eq(1)->filter('.promo-was')->text(), $row->eq(3)->text()]);
    }

    #[Group('ACMS-SHOP-0242')]
    #[Group('ACMS-SHOP-0085')]
    #[Group('ACMS-US-0101')]
    public function testEditOfAProductAndMoveOfItsCategoryTakeTheDiscount(): void
    {
        $this->signInOwner();
        $sale = $this->category('Распродажа', 2);
        self::markdown(Markdown::FIRST)->price = fn (PriceTag $tag): ?string => $sale->getId() === $this->em->find(Category::class, $tag->category)?->getParent()?->getId() ? Money::percent($tag->price, '90') : null;

        $this->edit('/admin/shop/categories/'.$this->goods->getId(), ['name' => 'Товары', 'parent' => (string) $sale->getId()]);
        $this->post(self::PRODUCTS.'/new', ['category' => (string) $this->goods->getId(), 'name' => 'Кружка', 'price' => '300']);
        self::assertSame([['300.00', '270.00']], $this->listed());

        $address = self::PRODUCTS.'/'.$this->em->getRepository(Product::class)->findOneBy([])?->getId();
        $this->edit($address, $fields = ['category' => (string) $this->goods->getId(), 'name' => 'Кружка', 'price' => '500', 'active' => '1']);
        self::assertSame([['500.00', '450.00']], $this->listed());

        $this->edit($address, ['price' => '', 'variants' => [['name' => 'S', 'price' => '200'], ['name' => 'L', 'price' => '100']]] + $fields);
        self::assertSame([['200.00', '180.00'], ['100.00', '90.00']], $this->listed());
        $this->edit($address, ['name' => 'Чашка', 'price' => '', 'variants' => array_map(
            static fn (array $row, string $price): array => ['price' => $price] + $row,
            [['id' => (string) $this->only()->getVariants()[0]->getId(), 'name' => 'S'], ['id' => (string) $this->only()->getVariants()[1]->getId(), 'name' => 'L']],
            ['200', '150'],
        )] + $fields);
        self::assertSame([['200.00', '180.00'], ['150.00', '135.00']], $this->listed());
        self::assertSame(['135.00', '150.00'], self::shown($this->only()));

        $this->edit('/admin/shop/categories/'.$this->goods->getId(), ['name' => 'Товары', 'parent' => '']);
        self::assertSame([['200.00', '200.00'], ['150.00', '150.00']], $this->listed());
        self::assertSame(['150.00', null], self::shown($this->only()));
    }

    #[Group('ACMS-SHOP-0242')]
    #[Group('ACMS-SEO-0027')]
    public function testDailyJobBringsThePricesInLineAndMarksThePages(): void
    {
        $this->configure([Indexing::NAME => '1']);
        self::mockTime('2026-08-10 10:00');
        $mug = $this->product($this->goods, 'Кружка', '300');
        self::markdown(Markdown::FIRST)->price = static fn (PriceTag $tag): string => '240';

        self::mockTime('2026-08-20 10:00');
        $this->runDailyJob();
        self::assertSame('240.00', $this->reread($mug)->lowest());
        $sitemap = $this->sitemap();
        self::assertStringContainsString('<lastmod>2026-08-20', $sitemap);

        self::mockTime('2026-08-21 10:00');
        $this->runDailyJob();
        self::assertSame($sitemap, $this->sitemap(), 'the same prices are no change of the pages');

        self::markdown(Markdown::FIRST)->price = null;
        $this->runDailyJob();
        self::assertSame(['300.00', null], self::shown($this->reread($mug)));
        self::assertStringContainsString('<lastmod>2026-08-21', $this->sitemap());
    }

    #[Group('ACMS-SHOP-0246')]
    #[TestWith(['300'])]
    #[TestWith(['310'])]
    #[TestWith(['0'])]
    public function testOnlyAPositivePriceBelowTheRegularOneIsADiscount(string $price): void
    {
        $this->product($this->goods, 'Кружка', '300');
        self::markdown(Markdown::FIRST)->price = static fn (PriceTag $tag): string => $price;

        self::assertSame(0, self::prices()->recount());
    }

    #[Group('ACMS-SHOP-0332')]
    public function testPriceListWithStoredPricesIsRecountedWithThoseOfTheShop(): void
    {
        $mug = $this->product($this->goods, 'Кружка', '300');
        $model = $this->product($this->goods, 'Модель', null, ['STL' => '1000'], position: 2);
        self::markdown(Markdown::FIRST)->price = static fn (PriceTag $tag): ?string => Ledger::CURRENCY === $tag->currency && null === $tag->variant ? Money::percent($tag->price, '90') : null;
        $ledger = self::service(Ledger::class);
        $ledger->changed = 2;

        self::assertSame([2, 2], [self::prices()->recount(), self::prices()->recount($model)]);
        $variant = Offer::join((int) $model->getId(), $model->getVariants()[0]->getId());
        self::assertSame([
            [null, [$mug->getId() => '300.00', $variant => '1000.00'], [$mug->getId() => '45.00']],
            [$model->getId(), [$variant => '1000.00'], []],
        ], $ledger->recounted);
    }

    /** @return list<array{?string, string}> */
    private function listed(): array
    {
        $product = $this->only();
        $variants = $product->getVariants();

        return [] === $variants
            ? [[$product->getPrice(), $product->lowest()]]
            : array_map(static fn ($variant): array => [$variant->getPrice(), $variant->current()], $variants);
    }

    private function only(): Product
    {
        $this->em->clear();

        return $this->em->getRepository(Product::class)->findOneBy([]) ?? self::fail('the product is added');
    }

    private function runDailyJob(): void
    {
        self::assertSame(Command::SUCCESS, self::command('adzercms:shop:popularity')->execute([]));
        $this->em->clear();
    }

    private function sitemap(): string
    {
        $this->client->request('GET', '/sitemap.xml');

        return (string) $this->client->getResponse()->getContent();
    }

    /** @param Markdown::FIRST|Markdown::SECOND $id */
    private static function markdown(string $id): Markdown
    {
        return self::service(Markdown::class, $id);
    }

    private static function prices(): Prices
    {
        return self::service(Prices::class);
    }

    /** @return array{?string, ?string} */
    private static function shown(Product $product): array
    {
        $price = self::service(ShownPrices::class)->of([$product])[(int) $product->getId()] ?? null;

        return [$price?->current, $price?->was];
    }

    private static function sum(string $amount): string
    {
        return self::phrase(Money::precise($amount));
    }
}

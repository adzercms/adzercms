<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Tests;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Entity\StoredFile;
use AdzerCMS\Opotopo\Tests\Marketplace;
use AdzerCMS\Shop\Entity\Category;
use AdzerCMS\Shop\Entity\Parcel;
use AdzerCMS\Shop\Entity\Product;
use AdzerCMS\Shop\Entity\Variant;
use AdzerCMS\Shop\Form\ProductEditor;
use AdzerCMS\Shop\Form\ProductForm;
use AdzerCMS\Shop\Listing\CommodityField;
use AdzerCMS\Shop\Listing\Details;
use AdzerCMS\Shop\Listing\Model3d;
use AdzerCMS\Shop\Listing\ShopListings;
use AdzerCMS\Shop\Sale\Offer;
use AdzerCMS\Shop\Sale\Offers;
use AdzerCMS\Shop\Sale\Prices;
use AdzerCMS\Shop\Sale\PriceTag;
use AdzerCMS\Shop\Sale\Terms;
use AdzerCMS\Shop\Tests\Fixture\Manual;
use AdzerCMS\Shop\Tests\Fixture\Passports;
use AdzerCMS\Shop\Tests\Fixture\Ration;
use AdzerCMS\Shop\Tests\Stand\Markdown;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Translation\StaticMessage;

final class ListingsTest extends ShopTestCase
{
    use Marketplace;

    private Category $cups;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connect();
        $this->cups = $this->category('Cups', 2, $this->category('Kitchen'));
    }

    protected function tearDown(): void
    {
        self::service(Passports::class)->given = [];
        self::service(Passports::class)->asked = [];
        $this->rule([]);
        parent::tearDown();
    }

    #[Group('ACMS-US-0038')]
    #[Group('ACMS-SHOP-0280')]
    #[Group('ACMS-SHOP-0281')]
    #[Group('ACMS-SHOP-0282')]
    #[Group('ACMS-SHOP-0284')]
    #[Group('ACMS-SHOP-0285')]
    #[Group('ACMS-SHOP-0349')]
    public function testProductsOnSaleGoToOpotopoByTheTermsOfTheShop(): void
    {
        $files = new Filesystem();
        $root = self::parameter('adzercms.files_dir');
        $files->dumpFile($root.'/shop/'.($photo = str_repeat('a', 32).'.webp'), self::dot());
        $files->dumpFile($root.'/manuals/stored.txt', 'how to glue');
        $cup = $this->product($this->cups, 'Cup', '300', description: 'Holds tea');
        $cup->show($photo);
        $this->em->flush();
        $shirt = $this->product($this->cups, 'Shirt', null, ['S' => '100', 'M' => '200', 'L' => '50']);
        [$small, $medium, $large] = array_map(static fn (Variant $variant): string => 'shop-'.$shirt->getId().'.'.$variant->getId(), $shirt->getVariants());
        $guide = $this->product($this->cups, 'Guide', null, ['PDF' => '90', 'DWG' => '120', 'STEP' => '500']);
        $book = $this->product($this->cups, 'Book', '40');
        $this->product($this->cups, 'Hidden', active: false);
        $this->product($this->cups, 'Banned');
        $refusal = new Refusal(new StaticMessage('Not for sale'));
        $this->rule([
            'Cup' => new Terms(price: '250.00'),
            'Shirt, S' => new Terms(limit: 2, left: 2),
            'Shirt, L' => new Terms(refusal: $refusal, left: 0),
            'Guide, STEP' => new Terms(refusal: $refusal),
            'Banned' => new Terms(refusal: $refusal),
        ]);
        $file = [new Manual(new StoredFile('Guide.txt', 'stored.txt', 'text/plain', 11))];
        self::service(Passports::class)->given = [
            'Cup' => new Details(['Volume' => 0.3, 'Handle' => true, 'Colors' => 'red, blue'], model: new Model3d('https://shop.example.test/cup.glb', pitch: -90)),
            'Guide' => new Details(files: array_fill_keys(array_map(static fn (Offer $offer): string => $offer->key(), Offers::positions($guide)), $file)),
            'Book' => new Details(files: [(string) $book->getId() => $file]),
        ];
        self::mockTime('2026-12-24 13:00 Europe/Moscow');

        $this->export('created 6, updated 0, unchanged 0, archived 0');

        $common = ['offerType' => 'PRODUCT', 'shopCategoryPath' => ['Kitchen', 'Cups'], 'quantityAt' => '2026-12-24T10:00:00.000000Z', 'variants' => []];
        self::assertEquals([
            ['sku' => 'shop-'.$cup->getId(), 'title' => 'Cup', 'description' => 'Holds tea', 'price' => 250, 'stockTracked' => false,
                'model3dUrl' => 'https://shop.example.test/cup.glb', 'model3dOrientation' => ['rollDeg' => 0, 'pitchDeg' => -90, 'yawDeg' => 0],
                'attributes' => ['Volume' => '0.3', 'Handle' => 'да', 'Colors' => 'red, blue'], 'imageFileIds' => [$this->uploads[0]['request']['fileId'] ?? null]] + $common,
            ['sku' => $small, 'title' => 'Shirt, S', 'price' => 100, 'quantity' => 2] + $common,
            ['sku' => $medium, 'title' => 'Shirt, M', 'price' => 200, 'stockTracked' => false] + $common,
            ['sku' => $large, 'title' => 'Shirt, L', 'price' => 50, 'quantity' => 0] + $common,
            ['sku' => 'shop-'.$guide->getId(), 'title' => 'Guide', 'price' => 90, 'stockTracked' => false, 'variants' => [$this->variant('PDF', 90), $this->variant('DWG', 120)]] + $common,
            ['sku' => 'shop-'.$book->getId(), 'title' => 'Book', 'price' => 40, 'stockTracked' => false, 'variants' => [$this->variant(self::phrase('shop.listing.files'), 40)]] + $common,
        ], self::items($this->synced[0]['body']));
        self::assertSame(['Guide.txt', 'how to glue'], [$this->uploads[1]['request']['filename'] ?? null, $this->uploads[1]['content']]);

        $this->activate($cup, false);
        self::mockTime('+1 hour');
        $this->export('created 0, updated 0, unchanged 5, archived 1');
        self::assertSame([$this->ads['shop-'.$cup->getId()]], $this->archived);
        self::assertSame([5, 4], self::service(Passports::class)->asked, 'the modules are asked once for all products');
    }

    #[Group('ACMS-US-0038')]
    #[Group('ACMS-SHOP-0318')]
    #[Group('ACMS-SHOP-0319')]
    public function testListingHasTheBrandTheBarcodeAndTheParcelOfItsPosition(): void
    {
        (new Filesystem())->dumpFile(self::parameter('adzercms.files_dir').'/manuals/stored.txt', 'how to glue');
        $parcel = static fn (string $weight): ?Parcel => Parcel::parse(['weight' => $weight, 'length' => '12.51', 'width' => '10', 'height' => '9']);
        $shirt = $this->product($this->cups, 'Shirt', null, ['S' => '100', 'M' => '200']);
        $shirt->brandAs('Weaver');
        $shirt->pack(null, $parcel('0,35'));
        $shirt->getVariants()[0]->pack('4006381333931', null);
        $shirt->getVariants()[1]->pack(null, $parcel('0.4'));
        $guide = $this->product($this->cups, 'Guide', '90');
        $guide->pack('96385074', $parcel('1'));
        $this->em->flush();
        self::service(Passports::class)->given = [
            'Guide' => new Details(files: [(string) $guide->getId() => [new Manual(new StoredFile('Guide.txt', 'stored.txt', 'text/plain', 11))]]),
        ];

        $this->export('created 3, updated 0, unchanged 0, archived 0');

        $sizes = ['lengthCm' => 13, 'widthCm' => 10, 'heightCm' => 9];
        self::assertEquals([
            ['Shirt, S', 'Weaver', '4006381333931', ['weightGrams' => 350] + $sizes],
            ['Shirt, M', 'Weaver', null, ['weightGrams' => 400] + $sizes],
            ['Guide', null, '96385074', null],
        ], array_map(static fn (array $item): array => [$item['title'], $item['brand'] ?? null, $item['barcode'] ?? null, $item['parcel'] ?? null], self::items($this->synced[0]['body'])));
    }

    #[Group('ACMS-US-0038')]
    #[Group('ACMS-SHOP-0353')]
    public function testCommodityCodeOfACategoryCoversItsProductsUntilAProductHasItsOwn(): void
    {
        $this->admin();
        $cup = $this->product($this->cups, 'Cup', '300');
        $this->product($this->cups, 'Plate', '70');
        $kitchen = '/admin/shop/categories/'.$this->cups->getParent()?->getId();
        $page = '/admin/shop/products/'.$cup->getId();
        $fields = ['category' => (string) $this->cups->getId(), 'name' => 'Cup', 'price' => '300', 'active' => '1'];
        $field = 'input[name="'.CommodityField::KEY.'['.CommodityField::NAME.']"]';
        $code = static fn (Crawler $form): array => $form->filter($field)->extract(['value', 'placeholder'])[0];

        $refused = $this->edit($kitchen, ['name' => 'Kitchen', CommodityField::KEY => [CommodityField::NAME => '6912 00 23']]);
        self::assertSame(self::phrase('shop.refusal.commodity_code'), trim($refused->filter('.field-refusal')->text()));

        $this->edit($kitchen, ['name' => 'Kitchen', CommodityField::KEY => [CommodityField::NAME => '6912 00 230 0']]);
        self::assertSame(['6912002300', ''], $code($this->arrive($kitchen)));
        self::assertSame(['', '6912002300'], $code($this->arrive('/admin/shop/categories/'.$this->cups->getId())));
        self::assertSame(['', '6912002300'], $code($this->arrive($page)));
        self::assertSame('6912002300', $this->reread($cup)->commodityCode());

        $this->edit($page, $fields + [CommodityField::KEY => [CommodityField::NAME => '234113120']]);
        self::assertSame(['23.41.13.120', '6912002300'], $code($this->arrive($page)));
        self::assertSame('23.41.13.120', $this->reread($cup)->commodityCode());

        $this->export('created 2, updated 0, unchanged 0, archived 0');
        self::assertEquals(
            [['classifier' => 'OKPD2', 'code' => '23.41.13.120'], ['classifier' => 'TNVED', 'code' => '6912002300']],
            array_column(self::items($this->synced[0]['body']), 'productCard'),
        );

        $this->edit($page, $fields + [CommodityField::KEY => [CommodityField::NAME => '']]);
        self::assertSame('6912002300', $this->reread($cup)->commodityCode());
    }

    #[Group('ACMS-US-0038')]
    #[Group('ACMS-SHOP-0311')]
    public function testEditSaleAndRemovalOfAProductReachItsListingAtOnce(): void
    {
        $shirt = $this->product($this->cups, 'Shirt', null, ['S' => '100', 'L' => '200']);
        $cup = $this->product($this->cups, 'Cup');
        $this->product($this->cups, 'Plate');
        $this->export('created 4, updated 0, unchanged 0, archived 0');
        $this->export('', 'adzercms:opotopo-changes');

        $editor = self::service(ProductEditor::class);
        $shirt = $this->reread($shirt);
        $sold = 'shop-'.$shirt->getId().'.'.$shirt->getVariants()[1]->getId();
        $rows = [['id' => (string) $shirt->getVariants()[0]->getId(), 'name' => 'S', 'price' => '150']];
        self::assertSame([], $editor->save(new ProductForm($shirt, $shirt->getCategory(), 'Shirt', '', '', $rows, true)));
        $this->export('created 0, updated 1, unchanged 0, archived 1', 'adzercms:opotopo-changes');
        self::assertSame([150], array_column(self::items($this->synced[1]['body']), 'price'));
        self::assertSame([$this->ads[$sold]], $this->archived);

        self::service(Markdown::class, Markdown::FIRST)->price = static fn (PriceTag $tag): ?string => $cup->getId() === $tag->product ? '240' : null;
        self::service(Prices::class)->recount();
        $this->export('created 0, updated 1, unchanged 0, archived 0', 'adzercms:opotopo-changes');
        self::assertSame([['shop-'.$cup->getId(), 240]], array_map(static fn (array $item): array => [$item['sku'], $item['price']], self::items($this->synced[2]['body'])));

        $editor->remove($this->reread($cup));
        $this->export('created 0, updated 0, unchanged 0, archived 1', 'adzercms:opotopo-changes');
        self::assertSame([$this->ads[$sold], $this->ads['shop-'.$cup->getId()]], $this->archived);
    }

    #[Group('ACMS-US-0038')]
    #[Group('ACMS-SHOP-0280')]
    #[Group('ACMS-SHOP-0283')]
    public function testLongNameAndPhotosBeyondTheLimitOfAListingAreCutOff(): void
    {
        $cup = $this->product($this->cups, str_repeat('Ж', Product::NAME), null, [str_repeat('Щ', Variant::NAME) => '300']);
        for ($at = 0; $at <= ShopListings::PHOTOS; ++$at) {
            $name = str_pad((string) $at, 32, '0', \STR_PAD_LEFT).'.webp';
            (new Filesystem())->dumpFile(self::parameter('adzercms.files_dir').'/shop/'.$name, self::dot().$at);
            $cup->show($name);
        }
        $this->em->flush();

        $this->export('created 1, updated 0, unchanged 0, archived 0');

        self::assertCount(ShopListings::PHOTOS, $this->uploads);
        self::assertSame([str_repeat('Ж', 134).', '.str_repeat('Щ', Variant::NAME)], array_column(self::items($this->synced[0]['body']), 'title'));
    }

    #[Group('ACMS-US-0038')]
    #[Group('ACMS-OTO-0027')]
    public function testProductRefusedByOpotopoIsNamedAndLinkedOnTheSettingsPage(): void
    {
        $this->admin();
        $shirt = $this->product($this->cups, 'Shirt', null, ['S' => '100', 'M' => '200']);
        [$small, $medium] = array_map(static fn (Variant $variant): string => 'shop-'.$shirt->getId().'.'.$variant->getId(), $shirt->getVariants());
        $reason = 'The shop category "Kitchen > Cups" is not mapped';
        $this->refusals[$medium] = ['error' => 'VALIDATION_ERROR', 'errorDetails' => ['category' => 'SHOP_CATEGORY_UNMAPPED:Kitchen > Cups'], 'errorText' => $reason];

        self::assertSame(Command::SUCCESS, self::command('adzercms:opotopo')->execute([]));

        $row = $this->client->request('GET', '/admin/settings/modules/opotopo')->filter('#refused tbody tr');
        self::assertSame(['Shirt, M', $medium, $reason], $row->filter('.clip, .line')->each(static fn (Crawler $cell): string => $cell->text()));
        self::assertSame('/admin/shop/products/'.$shirt->getId(), $row->attr('data-href'));
        self::assertArrayHasKey($small, $this->ads);
    }

    private function export(string $summary, string $command = 'adzercms:opotopo'): void
    {
        $job = self::command($command);
        self::assertSame(Command::SUCCESS, $job->execute([]), $job->getDisplay());
        self::assertSame($summary, trim($job->getDisplay()));
    }

    /** @param array<string, Terms> $terms */
    private function rule(array $terms): void
    {
        $ration = self::getContainer()->get(Ration::SENIOR);
        self::assertInstanceOf(Ration::class, $ration);
        $ration->terms = $terms;
    }

    /** @return array<string, mixed> */
    private function variant(string $name, int $price): array
    {
        return ['name' => $name, 'price' => $price, 'includes3dModel' => false, 'fileIds' => [$this->uploads[1]['request']['fileId'] ?? null]];
    }
}

<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Tests;

use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Shop\Entity\Category;
use AdzerCMS\Shop\Entity\Order;
use AdzerCMS\Shop\OrderStatus;
use AdzerCMS\Shop\ShopSettings;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\DomCrawler\Crawler;

final class JournalTest extends ShopTestCase
{
    use Configuration;

    private const string LIST = '/admin/journal?sort=field&order=asc&kind=';

    #[Group('ACMS-CORE-1341')]
    #[Group('ACMS-CORE-1347')]
    #[Group('ACMS-US-0111')]
    public function testEditsOfTheCatalogStandByTheLabelsOfItsForms(): void
    {
        $mugs = $this->category('Кружки');
        $long = str_repeat('Керамика ручной работы. ', 20);
        $product = $this->product($mugs, 'Кружка', null, ['250 мл' => '450'], description: $long.'Синяя');
        $this->signInOwner();

        $this->edit('/admin/shop/categories/'.$mugs->getId(), ['name' => 'Чашки']);
        $this->edit('/admin/shop/products/'.$product->getId(), [
            'category' => (string) $mugs->getId(),
            'name' => 'Кружка',
            'description' => $long.'Белая',
            'parcel' => ['weight' => '0,35', 'length' => '12', 'width' => '10', 'height' => '9'],
            'variants' => [['id' => (string) $product->getVariants()[0]->getId(), 'name' => '250 мл', 'price' => '500']],
        ]);

        self::assertSame([['Чашки', self::phrase('shop.column.name'), 'Кружки', 'Чашки']], $this->rows('shop.journal.category'));
        self::assertSame([['Кружка, 250 мл', self::phrase('shop.column.price'), '450.00', '500.00']], $this->rows('shop.journal.variant'), 'the lowest price of the product is counted from it');
        $edits = array_column($this->rows('shop.journal.product'), null, 1);
        self::assertEqualsCanonicalizing([
            self::phrase('core.state.active'),
            self::phrase('shop.field.description'),
            ...array_map(static fn (string $size): string => self::phrase('shop.journal.parcel.'.$size), ['weight', 'length', 'width', 'height']),
        ], array_keys($edits));
        self::assertSame(['—', '350'], \array_slice($edits[self::phrase('shop.journal.parcel.weight')], 2));
        self::assertStringEndsWith('Синяя', $edits[self::phrase('shop.field.description')][2]);
        self::assertStringEndsWith('Белая', $edits[self::phrase('shop.field.description')][3], 'a long text goes from its first difference');
    }

    #[Group('ACMS-CORE-1340')]
    #[Group('ACMS-US-0111')]
    public function testRecordAddedAndDroppedStandsByTheWordInTheColumnOfTheNewValue(): void
    {
        $this->signInOwner();
        $this->post('/admin/shop/categories/new', ['name' => 'Кружки']);
        $category = $this->em->getRepository(Category::class)->findOneBy(['name' => 'Кружки']) ?? self::fail('the category is added');
        $this->post('/admin/shop/categories/'.$category->getId().'/drop');

        self::assertEqualsCanonicalizing([
            ['Кружки', '—', '—', self::phrase('core.journal.created')],
            ['Кружки', '—', '—', self::phrase('core.journal.removed')],
        ], $this->rows('shop.journal.category'));
    }

    #[Group('ACMS-CORE-1338')]
    #[Group('ACMS-CORE-1348')]
    #[Group('ACMS-US-0111')]
    public function testOrderStandsByItsNumberWithTheEditsOfTheAdministratorOnly(): void
    {
        $this->configure([ShopSettings::DELIVERY => '1', ShopSettings::ON_RECEIPT => '1']);
        $mug = $this->product($this->category('Кружки'), 'Кружка', '300');
        $taken = function () use ($mug): string {
            $this->post('/shop/cart', ['product' => (string) $mug->getId()]);
            $this->post('/shop/order', ['name' => 'Анна', 'phone' => '89991234567', 'address' => 'Мира, 5']);
            $this->em->clear();

            return (string) ($this->em->getRepository(Order::class)->findOneBy([], ['id' => 'DESC']) ?? self::fail('the order is taken'))->getId();
        };

        $this->client->loginUser($this->record('79990000010'));
        $taken();
        $this->signInOwner();
        self::assertSame([], $this->rows('shop.journal.order'), 'a buyer takes an order of their own');

        $number = $taken();
        $this->post('/admin/shop/orders/'.$number, ['status' => OrderStatus::InProgress->value]);

        self::assertEqualsCanonicalizing([
            [$number, '—', '—', self::phrase('core.journal.created')],
            [$number, self::phrase('core.column.status'), self::phrase('shop.status.new'), self::phrase('shop.status.progress')],
        ], $this->rows('shop.journal.order'));
    }

    /** @return list<array{string, string, string, string}> */
    private function rows(string $kind): array
    {
        return $this->arrive(self::LIST.$kind)->filter('tbody tr')->reduce(static fn (Crawler $row): bool => $row->filter('td')->count() > 1)->each(static fn (Crawler $row): array => [
            trim($row->filter('td')->eq(3)->text()),
            trim($row->filter('td')->eq(4)->text()),
            trim($row->filter('td')->eq(5)->text()),
            trim($row->filter('td')->eq(6)->text()),
        ]);
    }
}

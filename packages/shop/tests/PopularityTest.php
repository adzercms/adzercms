<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Tests;

use AdzerCMS\Core\Seo\Indexing;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Shop\Entity\Category;
use AdzerCMS\Shop\Entity\Order;
use AdzerCMS\Shop\Entity\Product;
use AdzerCMS\Shop\OrderStatus;
use AdzerCMS\Shop\Payment\OnReceiptWay;
use AdzerCMS\Shop\Popularity;
use AdzerCMS\Shop\Receipt;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\DomCrawler\Crawler;

final class PopularityTest extends ShopTestCase
{
    use Configuration;

    private Category $shelf;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shelf = $this->category('Посуда');
    }

    #[Group('ACMS-SHOP-0191')]
    #[Group('ACMS-SHOP-0192')]
    #[Group('ACMS-US-0042')]
    public function testBestSellersCarryTheMarkWhileTheirOrdersCount(): void
    {
        self::mockTime('2025-08-09 10:00');
        $this->sell($this->product($this->shelf, 'Прошлогодняя', '100'), 9);
        self::mockTime('2026-08-10 10:00');
        $received = $this->sell($this->product($this->shelf, 'Кружка', '300'), 3, OrderStatus::Done, paid: false);
        foreach (range(1, Popularity::SHARE) as $number) {
            $this->sell($this->product($this->shelf, 'Ложка '.$number, '100'), 1);
        }
        $this->sell($this->product($this->shelf, 'Отменённая', '100'), 9, OrderStatus::Cancelled);
        $this->sell($this->product($this->shelf, 'Неоплаченная', '100'), 9, paid: false);
        $this->sell($this->product($this->shelf, 'Скрытая', '100', active: false), 9);

        self::assertSame(['Кружка', 'Ложка '.Popularity::SHARE], $this->marked());

        $this->reread($received)->cancel(false);
        $this->em->flush();

        self::assertSame(['Ложка '.Popularity::SHARE], $this->marked());
    }

    #[Group('ACMS-SHOP-0191')]
    public function testCountOfSalesIsNoChangeOfThePages(): void
    {
        $this->configure([Indexing::NAME => '1']);
        self::mockTime('2026-08-10 10:00');
        $this->sell($this->product($this->shelf, 'Кружка', '300'), 1);
        $sitemap = $this->sitemap();
        self::assertStringContainsString('<lastmod>2026-08-10', $sitemap);

        self::mockTime('2026-08-20 10:00');

        self::assertSame(['Кружка'], $this->marked());
        self::assertSame($sitemap, $this->sitemap());
    }

    private function sell(Product $product, int $quantity, OrderStatus $status = OrderStatus::New, bool $paid = true): Order
    {
        $order = new Order('Анна', '79991234567', null, Receipt::Pickup, 'center', 'Ленина, 1', null, null, OnReceiptWay::KEY, null, '900.00');
        $order->hold($product, $product->getName(), null, '100.00', $quantity);
        if ($paid) {
            $order->settle();
        }
        $order->stage($status);
        $this->em->persist($order);
        $this->em->flush();

        return $order;
    }

    /** @return list<string> */
    private function marked(): array
    {
        self::assertSame(Command::SUCCESS, self::command('adzercms:shop:popularity')->execute([]));
        $this->em->clear();
        $cards = $this->arrive('/shop')->filter('.offer-card')->reduce(static fn (Crawler $card): bool => $card->filter('.offer-badge')->count() > 0);

        return $cards->each(static fn (Crawler $card): string => $card->filter('.offer-title')->text());
    }

    private function sitemap(): string
    {
        $this->client->request('GET', '/sitemap.xml');

        return (string) $this->client->getResponse()->getContent();
    }
}

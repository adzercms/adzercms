<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Tests;

use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Core\Setting\Language;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\Delivery;
use AdzerCMS\Core\Tests\SplitHosts;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Shop\Controller\Admin\OrderController;
use AdzerCMS\Shop\Entity\Order;
use AdzerCMS\Shop\OrderStatus;
use AdzerCMS\Shop\ShopSettings;
use AdzerCMS\Shop\Tests\Stand\Dollars;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Mime\Email;

final class OrderZoneTest extends ShopTestCase
{
    use Configuration;
    use Delivery;
    use SplitHosts;

    private const string BUYER = 'anna@example.test';
    private const string OWNER = 'owner@example.test';

    #[Group('ACMS-SHOP-0027')]
    #[Group('ACMS-SHOP-0048')]
    #[Group('ACMS-SHOP-0288')]
    #[Group('ACMS-SHOP-0310')]
    #[Group('ACMS-CORE-1320')]
    #[Group('ACMS-US-0107')]
    #[Group('ACMS-US-0108')]
    public function testOrderKeepsTheZoneTheCurrencyAndTheTextsItWasTakenWith(): void
    {
        $order = $this->taken();

        self::assertSame(['en', Dollars::CURRENCY, '180.00'], [$order->getZone(), $order->getCurrency(), $order->getTotal()]);
        [$notice, $letter] = $this->letters();
        foreach (['Кружка, 250 мл × 2: '.self::sum('180', 'ru'), self::CABINET.'/admin/shop/orders/'.$order->getId()] as $line) {
            self::assertStringContainsString($line, $notice[self::OWNER]);
        }
        $page = self::ZONE.'/shop/order/'.$order->getKey();
        foreach (['Mug, 250 ml × 2: '.self::sum('180', 'en'), $page] as $line) {
            self::assertStringContainsString($line, $letter[self::BUYER]);
        }

        self::service(Dollars::class)->open = false;
        self::assertSame([['Mug250 ml', self::sum('90', 'en'), '2', self::sum('180', 'en')]], self::lines($this->arrive($page)));
        self::assertSame(self::sum('180', 'en'), trim($this->arrive(self::ZONE.'/cabinet/orders')->filter('tbody td')->eq(1)->text()));

        $this->signInOwner();
        $admin = $this->arrive(self::CABINET.'/admin/shop/orders/'.$order->getId());
        self::assertSame([['Кружка250 мл', self::sum('90', 'ru'), '2', self::sum('180', 'ru')]], self::lines($admin));
        self::assertSame('en.localhost', self::tile($admin, self::phrase('shop.order.site')));
        self::assertSame(self::sum('180', 'ru').'en.localhost', trim($this->arrive(self::CABINET.'/admin/shop/orders')->filter('tbody td')->eq(2)->text()));

        $this->post(self::CABINET.'/admin/shop/orders/'.$order->getId(), [OrderController::STATUS => OrderStatus::Cancelled->value]);
        $letter = explode("\n", $this->letterText());
        self::assertSame([self::phrase('shop.notice.cancelled', ['number' => $order->getId()], 'en'), $page], [$letter[0], end($letter)], 'the owner cancels it at the main address');
    }

    private function taken(): Order
    {
        self::service(Dollars::class)->open = true;
        $this->configure([...self::MAIL, Language::NAME => 'ru', Field::key(Language::NAME, 'en') => 'en', ShopSettings::DELIVERY => '1', ShopSettings::ON_RECEIPT => '1']);
        $this->signInOwner();
        $this->owner?->setEmail(self::OWNER);
        $mug = $this->product($this->category('Кружки'), 'Кружка', null, ['250 мл' => '900']);
        $mug->translate(['en' => ['name' => 'Mug']]);
        $mug->getVariants()[0]->translate(['en' => ['name' => '250 ml']]);
        $buyer = $this->record('79990000021', self::BUYER);
        $this->em->flush();
        $this->client->loginUser($buyer);

        $this->post(self::ZONE.'/shop/cart', ['product' => (string) $mug->getId(), 'variant' => (string) $mug->getVariants()[0]->getId(), 'quantity' => '2']);
        $this->post(self::ZONE.'/shop/order', ['name' => 'Анна', 'phone' => '89991234567', 'email' => self::BUYER, 'address' => 'Мира, 5']);

        return $this->em->getRepository(Order::class)->findOneBy([]) ?? self::fail('the order is taken');
    }

    /** @return list<array<string, string>> */
    private function letters(): array
    {
        return array_map(
            static fn (object $letter): array => $letter instanceof Email ? [$letter->getTo()[0]->getAddress() => (string) $letter->getTextBody()] : self::fail('a letter is sent'),
            array_values(self::getMailerMessages()),
        );
    }

    /** @return list<list<string>> */
    private static function lines(Crawler $page): array
    {
        return $page->filter('tbody tr')->each(static fn (Crawler $row): array => $row->filter('td')->each(static fn (Crawler $cell): string => trim($cell->text())));
    }

    private static function sum(string $amount, string $locale): string
    {
        return self::phrase(Money::precise($amount, Dollars::CURRENCY), locale: $locale);
    }
}

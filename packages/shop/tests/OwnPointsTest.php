<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Tests;

use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Shop\Entity\Order;
use AdzerCMS\Shop\OwnPoints;
use AdzerCMS\Shop\PickupPoint;
use AdzerCMS\Shop\ShopSettings;
use AdzerCMS\Shop\Tests\Fixture\Counters;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\DomCrawler\Crawler;

final class OwnPointsTest extends ShopTestCase
{
    use Configuration;

    #[Group('ACMS-SHOP-0012')]
    #[Group('ACMS-SHOP-0013')]
    #[Group('ACMS-US-0043')]
    public function testBuyerPicksPointTheOwnerTypedInTheSettings(): void
    {
        self::service(Counters::class)->points = [new PickupPoint('center', 'Ленина, 1')];
        $this->configure([ShopSettings::PICKUP => '1', ShopSettings::ON_RECEIPT => '1', OwnPoints::NAME => json_encode([
            [OwnPoints::ADDRESS => 'Мира, 5', OwnPoints::HOURS => '10:00–20:00'],
            [OwnPoints::HOURS => '09:00–18:00'],
        ], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE)]);
        $mug = $this->product($this->category('Кружки'), 'Кружка', '450');
        $this->post('/shop/cart', ['product' => (string) $mug->getId(), 'quantity' => '1']);

        $points = $this->client->request('GET', '/shop/cart')->filter('input[name="point"]');
        $offered = $points->each(static fn (Crawler $point): string => $point->closest('label')?->text() ?? '');
        sort($offered);
        self::assertSame(['Ленина, 1', 'Мира, 5 10:00–20:00'], $offered);

        $typed = $points->reduce(static fn (Crawler $point): bool => 'center' !== $point->attr('value'))->attr('value');
        $this->post('/shop/order', ['name' => 'Анна', 'phone' => '89991234567', 'point' => (string) $typed]);
        self::assertSame('Мира, 5', $this->em->getRepository(Order::class)->findOneBy([])?->getPointAddress());
    }
}

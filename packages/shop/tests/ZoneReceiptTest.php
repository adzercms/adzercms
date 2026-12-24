<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Tests;

use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Core\Setting\Toggle;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\SplitHosts;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Shop\Entity\Order;
use AdzerCMS\Shop\Entity\Product;
use AdzerCMS\Shop\OwnPoints;
use AdzerCMS\Shop\ShopSettings;
use AdzerCMS\Shop\Tests\Stand\Dollars;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\DomCrawler\Crawler;

final class ZoneReceiptTest extends ShopTestCase
{
    use Configuration;
    use SplitHosts;

    private const string SETTINGS = self::CABINET.'/admin/settings/modules/shop';
    private const string CART = self::ZONE.'/shop/cart';

    #[Group('ACMS-SHOP-0296')]
    #[Group('ACMS-SHOP-0333')]
    #[Group('ACMS-CORE-1322')]
    #[Group('ACMS-CORE-1345')]
    #[Group('ACMS-US-0108')]
    public function testZoneHasReceiptOfItsOwnAndTheDeliveryPriceOfTheMainOneByTheRate(): void
    {
        self::service(Dollars::class)->open = true;
        $this->configure([
            ShopSettings::PICKUP => Toggle::On->value,
            ShopSettings::DELIVERY => Toggle::On->value,
            ShopSettings::DELIVERY_PRICE => '295',
            ShopSettings::ON_RECEIPT => Toggle::On->value,
            OwnPoints::NAME => self::points('Ленина, 1', 'Мира, 5', 'Садовая, 7'),
        ]);
        $this->signInOwner();
        $mug = $this->product($this->category('Кружки'), 'Кружка', null, ['250 мл' => '900']);

        $form = $this->arrive(self::SETTINGS.'?zone=en');
        self::assertSame(['', '30'], self::typed($form, Field::key(ShopSettings::DELIVERY_PRICE, 'en')));
        self::assertSame(
            [['', 'Ленина, 1'], ['', 'Мира, 5'], ['', 'Садовая, 7']],
            array_map(static fn (int $row): array => self::typed($form, Field::key(OwnPoints::NAME, 'en').']['.$row.'][address'), range(0, 2)),
            'an empty group of rows shows every row of the main site',
        );

        self::assertSame([['Ленина, 1', 'Мира, 5', 'Садовая, 7'], [self::sum('30')]], $this->offered($mug));

        $this->edit(self::SETTINGS.'?zone=en', ['value' => [
            Field::key(OwnPoints::NAME, 'en') => [[OwnPoints::ADDRESS => 'Baker St., 221B', OwnPoints::HOURS => '']],
            Field::key(ShopSettings::DELIVERY_PRICE, 'en') => '7.5',
        ]]);
        $form = $this->arrive(self::SETTINGS.'?zone=en');
        self::assertSame([['Baker St., 221B', null], ['', null]], [self::typed($form, Field::key(OwnPoints::NAME, 'en').'][0][address'), self::typed($form, Field::key(OwnPoints::NAME, 'en').'][1][address')]);
        self::assertSame([['Baker St., 221B'], [self::sum('7.5')]], $this->offered($mug));

        $this->post(self::ZONE.'/shop/order', ['name' => 'Anna', 'phone' => '89991234567', 'receipt' => 'delivery', 'address' => 'Baker St., 5']);
        self::assertSame('7.50', $this->em->getRepository(Order::class)->findOneBy([])?->getDeliveryPrice());

        $this->unconfigure(Field::key(ShopSettings::DELIVERY_PRICE, 'en'));
        self::service(Dollars::class)->quoted = false;
        self::assertSame([['Baker St., 221B'], []], $this->offered($mug), 'nothing is delivered for a price the currency has no rate for');
    }

    /** @return array{list<string>, list<string>} */
    private function offered(Product $product): array
    {
        $this->post(self::CART, ['product' => (string) $product->getId(), 'variant' => (string) $product->getVariants()[0]->getId(), 'quantity' => '1']);
        $cart = $this->arrive(self::CART);

        return [
            $cart->filter('fieldset.choices')->reduce(static fn (Crawler $choice): bool => self::phrase('shop.field.point') === $choice->filter('legend')->text())->filter('label > span:not(.muted)')->each(static fn (Crawler $point): string => $point->text()),
            $cart->filter('input[value="delivery"] ~ .muted')->each(static fn (Crawler $price): string => $price->text()),
        ];
    }

    /** @return array{?string, ?string} */
    private static function typed(Crawler $form, string $name): array
    {
        $field = $form->filter('input[name="value['.$name.']"]');

        return [$field->attr('value'), $field->attr('placeholder')];
    }

    private static function points(string ...$addresses): string
    {
        return json_encode(array_map(static fn (string $address): array => [OwnPoints::ADDRESS => $address], $addresses), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE);
    }

    private static function sum(string $amount): string
    {
        return self::phrase(Money::precise($amount, Dollars::CURRENCY));
    }
}

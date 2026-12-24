<?php

declare(strict_types=1);

namespace AdzerCMS\Shop;

use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Contracts\Setting\Type;
use AdzerCMS\Core\Setting\Settings;

use function Symfony\Component\Translation\t;

final readonly class OwnPoints implements PickupPoints
{
    public const NAME = 'shop.points';
    public const ADDRESS = 'address';
    public const HOURS = 'hours';

    public function __construct(private Settings $settings)
    {
    }

    public static function field(): Field
    {
        return new Field(self::NAME, t('shop.setting.points'), Type::Rows, fields: [
            new Field(self::ADDRESS, t('shop.setting.point_address')),
            new Field(self::HOURS, t('shop.setting.point_hours')),
        ], zoned: true);
    }

    public function points(): array
    {
        $points = [];
        foreach ($this->settings->entries(self::field()) as $row) {
            $address = $row[self::ADDRESS];
            if ('' !== $address) {
                $points[$address] = new PickupPoint(hash('xxh128', $address), $address, '' === $row[self::HOURS] ? null : $row[self::HOURS]);
            }
        }

        return array_values($points);
    }
}

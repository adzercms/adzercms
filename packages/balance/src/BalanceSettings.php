<?php

declare(strict_types=1);

namespace AdzerCMS\Balance;

use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Contracts\Setting\Owner;
use AdzerCMS\Contracts\Setting\Type;
use AdzerCMS\Core\Setting\Settings;
use AdzerCMS\Core\Ui\Money;

use function Symfony\Component\Translation\t;

final readonly class BalanceSettings implements Owner
{
    public const MIN_AMOUNT = 'balance.min_amount';
    public const PRESETS = 'balance.presets';
    public const DEFAULT_AMOUNT = 'balance.default_amount';

    private const DEFAULT_MIN_AMOUNT = '1';

    public function __construct(private Settings $settings)
    {
    }

    public function settingFields(): array
    {
        return [
            new Field(self::MIN_AMOUNT, t('balance.setting.min_amount'), Type::Decimal),
            new Field(self::PRESETS, t('balance.setting.presets')),
            new Field(self::DEFAULT_AMOUNT, t('balance.setting.default_amount'), Type::Decimal),
        ];
    }

    public function minimum(): string
    {
        return Money::parse($this->settings->get(self::MIN_AMOUNT)) ?? Money::normalize(self::DEFAULT_MIN_AMOUNT);
    }

    /** @return list<string> */
    public function presets(): array
    {
        $presets = [];
        foreach (explode(',', $this->settings->get(self::PRESETS)) as $value) {
            $preset = Money::parse($value);
            if (null !== $preset) {
                $presets[] = $preset;
            }
        }

        return array_values(array_unique($presets));
    }

    public function usual(): ?string
    {
        return Money::parse($this->settings->get(self::DEFAULT_AMOUNT));
    }
}

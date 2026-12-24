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
    private const SEPARATOR = ',';

    public function __construct(private Settings $settings, private Currencies $currencies)
    {
    }

    // ACMS-BAL-0020
    public function settingFields(): array
    {
        return [
            new Field(self::MIN_AMOUNT, t('balance.setting.min_amount'), Type::Decimal, zoned: true, inherited: $this->exchanged(...)),
            new Field(self::PRESETS, t('balance.setting.presets'), zoned: true, inherited: $this->exchanged(...)),
            new Field(self::DEFAULT_AMOUNT, t('balance.setting.default_amount'), Type::Decimal, zoned: true, inherited: $this->exchanged(...)),
        ];
    }

    public function minimum(): string
    {
        return $this->amounts(self::MIN_AMOUNT)[0] ?? Money::normalize(self::DEFAULT_MIN_AMOUNT);
    }

    /** @return list<string> */
    public function presets(): array
    {
        return array_values(array_unique($this->amounts(self::PRESETS)));
    }

    public function usual(): ?string
    {
        return $this->amounts(self::DEFAULT_AMOUNT)[0] ?? null;
    }

    /** @return list<string> */
    private function amounts(string $name): array
    {
        $value = $this->settings->get($name);

        return self::parsed($this->settings->inherited($name) ? $this->exchanged($value) : $value);
    }

    private function exchanged(string $value): string
    {
        return implode(self::SEPARATOR.' ', array_map(Money::plain(...), array_filter(array_map($this->currencies->into(...), self::parsed($value)), is_string(...))));
    }

    /** @return list<string> */
    private static function parsed(string $value): array
    {
        return array_values(array_filter(array_map(Money::parse(...), explode(self::SEPARATOR, $value)), is_string(...)));
    }
}

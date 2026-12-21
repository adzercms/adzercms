<?php

declare(strict_types=1);

namespace AdzerCMS\Invoices;

use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Contracts\Setting\Owner;
use AdzerCMS\Core\Setting\Settings;

use function Symfony\Component\Translation\t;

final readonly class InvoiceSettings implements Owner
{
    public const VAT_PERCENT = 'invoices.vat_percent';
    public const DUE_DAYS = 'invoices.due_days';
    public const BASIS = 'invoices.basis';

    private const DEFAULT_DUE_DAYS = 5;

    public function __construct(private Settings $settings)
    {
    }

    public function settingFields(): array
    {
        return [
            new Field(self::VAT_PERCENT, t('invoices.setting.vat_percent')),
            new Field(self::DUE_DAYS, t('invoices.setting.due_days')),
            new Field(self::BASIS, t('invoices.setting.basis')),
        ];
    }

    public function vatPercent(): int
    {
        return max(0, min(100, $this->settings->int(self::VAT_PERCENT, 0)));
    }

    public function dueDays(): int
    {
        return max(1, $this->settings->int(self::DUE_DAYS, self::DEFAULT_DUE_DAYS));
    }

    public function basis(): string
    {
        return $this->settings->get(self::BASIS);
    }
}

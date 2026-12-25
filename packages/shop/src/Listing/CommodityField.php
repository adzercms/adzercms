<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Listing;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Shop\CommodityCode;
use AdzerCMS\Shop\Entity\Category;
use AdzerCMS\Shop\Entity\Product;
use AdzerCMS\Shop\Form\SectionPanel;

use function Symfony\Component\Translation\t;

// ACMS-SHOP-0353
final readonly class CommodityField
{
    public const string KEY = 'opotopo';
    public const string NAME = 'commodity_code';

    private function __construct(private ?string $typed)
    {
    }

    /** @param array<array-key, mixed>|null $input */
    public static function of(?array $input): self
    {
        $typed = $input[self::NAME] ?? null;

        return new self(\is_string($typed) ? trim($typed) : null);
    }

    public function panel(Category|Product|null $record, ?Category $parent): SectionPanel
    {
        return new SectionPanel(t('core.opotopo.name'), '@Shop/admin/_commodity.html.twig', [
            'code' => $this->typed ?? $record?->getCommodityCode(),
            'inherited' => $parent?->commodityCode(),
        ]);
    }

    /** @return array<string, Refusal> */
    public function check(): array
    {
        return '' === (string) $this->typed || null !== CommodityCode::parse((string) $this->typed) ? [] : [self::NAME => new Refusal(t('shop.refusal.commodity_code'))];
    }

    public function save(Category|Product $record): void
    {
        if (null !== $this->typed) {
            $record->classify(CommodityCode::parse($this->typed));
        }
    }
}

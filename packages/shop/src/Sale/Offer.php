<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Sale;

use AdzerCMS\Core\Site\TranslatedRecord;
use AdzerCMS\Shop\Entity\Parcel;
use AdzerCMS\Shop\Entity\Product;
use AdzerCMS\Shop\Entity\Variant;

/** @phpstan-import-type Translations from TranslatedRecord */
final readonly class Offer
{
    private const GLUE = '.';

    public function __construct(
        public Product $product,
        public ?Variant $variant,
        public ?Price $listed = null,
        public Terms $terms = new Terms(),
    ) {
    }

    public static function join(int $product, ?int $variant): string
    {
        return null === $variant ? (string) $product : $product.self::GLUE.$variant;
    }

    /** @return array{int, ?int} */
    public static function ids(string $key): array
    {
        $ids = explode(self::GLUE, $key, 2);

        return [(int) $ids[0], isset($ids[1]) ? (int) $ids[1] : null];
    }

    public function key(): string
    {
        return self::join((int) $this->product->getId(), $this->variant?->getId());
    }

    public function name(?int $limit = null): string
    {
        $variant = null === $this->variant ? '' : ', '.$this->variant->getName();

        return mb_substr($this->product->getName(), 0, null === $limit ? null : $limit - mb_strlen($variant)).$variant;
    }

    /** @return Translations */
    public function translations(): array
    {
        $translations = [];
        foreach (['name' => $this->product, 'variant' => $this->variant] as $field => $record) {
            foreach ($record?->getTranslations() ?? [] as $language => $texts) {
                $translations[$language][$field] = $texts['name'] ?? '';
            }
        }

        return $translations;
    }

    public function barcode(): ?string
    {
        return ($this->variant ?? $this->product)->getBarcode();
    }

    public function parcel(): ?Parcel
    {
        return $this->variant?->getParcel() ?? $this->product->getParcel();
    }

    public function shown(): ?Price
    {
        return null === $this->terms->price ? $this->listed : new Price($this->terms->price, $this->terms->was);
    }

    public function price(): string
    {
        return $this->shown()->current ?? throw new \LogicException(\sprintf('The price list has no price of the position %s', $this->key()));
    }

    public function was(): ?string
    {
        return $this->shown()?->was;
    }

    public function at(string $price): self
    {
        return $this->on($this->terms->at($price, $this->was() ?? $this->price()));
    }

    public function on(Terms $terms): self
    {
        return new self($this->product, $this->variant, $this->listed, $terms);
    }
}

<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Entity;

use AdzerCMS\Core\Site\TranslatedRecord;
use AdzerCMS\Core\Site\TranslatedTexts;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Payments\ItemSubject;
use AdzerCMS\Shop\Returned;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'shop_order_item')]
#[ORM\Index(name: 'idx_shop_order_item_order', columns: ['order_id'])]
#[ORM\Index(name: 'idx_shop_order_item_product', columns: ['product_id'])]
#[ORM\Index(name: 'idx_shop_order_item_variant', columns: ['variant_id'])]
#[ORM\Index(name: 'idx_shop_order_item_purchase', columns: ['purchase_id'])]
class OrderItem implements TranslatedRecord
{
    use TranslatedTexts;

    public const SUBJECT = 32;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(options: ['default' => 0])]
    private int $returned = 0;

    #[ORM\Column(options: ['default' => 0])]
    private int $restocked = 0;

    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'items')]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Order $order,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(onDelete: 'SET NULL')]
        private ?Product $product,
        #[ORM\Column(length: Product::NAME)]
        private string $name,
        #[ORM\Column(length: Variant::NAME, nullable: true)]
        private ?string $variant,
        #[ORM\Column(type: Types::DECIMAL, precision: 12, scale: 2)]
        private string $price,
        #[ORM\Column]
        private int $quantity,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(name: 'variant_id', onDelete: 'SET NULL')]
        private ?Variant $chosen = null,
        #[ORM\Column]
        private bool $delivered = true,
        #[ORM\Column(length: self::SUBJECT, nullable: true)]
        private ?string $subject = null,
        #[ORM\Column(type: Types::GUID, nullable: true)]
        private ?string $purchaseId = null,
    ) {
    }

    public static function translated(): array
    {
        return ['name' => Product::NAME, 'variant' => Variant::NAME];
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOrder(): Order
    {
        return $this->order;
    }

    public function getProduct(): ?Product
    {
        return $this->product;
    }

    public function getName(): string
    {
        return $this->translation('name') ?? $this->name;
    }

    public function getVariant(): ?string
    {
        return $this->translation('variant') ?? $this->variant;
    }

    public function title(): string
    {
        return implode(', ', array_filter([$this->getName(), $this->getVariant()], is_string(...)));
    }

    public function getPrice(): string
    {
        return $this->price;
    }

    public function getQuantity(): int
    {
        return $this->quantity;
    }

    public function getReturned(): int
    {
        return $this->returned;
    }

    public function giveBack(Returned $returned): int
    {
        $this->returned = max($this->returned, $returned->refunded);
        $fresh = max(0, $returned->restocked - $this->restocked);
        $this->restocked += $fresh;

        return $fresh;
    }

    public function getPurchaseId(): ?string
    {
        return $this->purchaseId;
    }

    public function getChosen(): ?Variant
    {
        return $this->chosen;
    }

    public function isDelivered(): bool
    {
        return $this->delivered;
    }

    public function getSubject(): ?ItemSubject
    {
        return null === $this->subject ? null : ItemSubject::from($this->subject);
    }

    public function sum(): string
    {
        return Money::multiply($this->price, $this->quantity);
    }
}

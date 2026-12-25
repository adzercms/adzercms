<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Entity;

use AdzerCMS\Contracts\Journal\Journaled;
use AdzerCMS\Contracts\Journal\Observed;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Site\Hosts;
use AdzerCMS\Core\Site\TranslatedRecord;
use AdzerCMS\Core\Site\ZonedRecord;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Payments\ItemSubject;
use AdzerCMS\Shop\OrderStatus;
use AdzerCMS\Shop\Receipt;
use AdzerCMS\Shop\Returned;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

use function Symfony\Component\Clock\now;

/** @phpstan-import-type Translations from TranslatedRecord */
#[ORM\Entity]
#[ORM\Table(name: 'shop_order')]
#[ORM\UniqueConstraint(name: 'uniq_shop_order_key', columns: ['page_key'])]
#[ORM\UniqueConstraint(name: 'uniq_shop_order_fulfillment', columns: ['fulfillment_id'])]
#[ORM\Index(name: 'idx_shop_order_status_arrived', columns: ['status', 'arrived'])]
#[ORM\Index(name: 'idx_shop_order_buyer', columns: ['buyer_id'])]
#[ORM\Index(name: 'idx_shop_order_sold', columns: ['sold_at'])]
#[Journaled('shop.journal.order', labels: ['status' => 'core.column.status'])]
class Order implements ZonedRecord
{
    public const KEY = 32;
    public const NAME = 190;
    public const PHONE = 32;
    public const EMAIL = 254;
    public const POINT = 64;
    public const ADDRESS = 255;
    public const COMMENT = 2000;
    public const PAYMENT = 16;
    public const CURRENCY = 3;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(name: 'page_key', length: self::KEY)]
    private string $key;

    #[ORM\Column]
    private bool $paid = false;

    #[ORM\Column]
    private bool $refunded = false;

    #[ORM\Column(type: Types::DECIMAL, precision: 12, scale: 2, options: ['default' => '0.00'])]
    #[Observed]
    private string $fromBalance = '0.00';

    #[ORM\Column(length: 16, enumType: OrderStatus::class)]
    private OrderStatus $status;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $arrived;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    #[Observed]
    private ?\DateTimeImmutable $deadline = null;

    #[ORM\Column(options: ['default' => false])]
    #[Observed]
    private bool $lapsed = false;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    #[Observed]
    private ?\DateTimeImmutable $soldAt = null;

    /** @var Collection<int, OrderItem> */
    #[ORM\OneToMany(targetEntity: OrderItem::class, mappedBy: 'order', cascade: ['persist'])]
    #[ORM\OrderBy(['id' => 'ASC'])]
    private Collection $items;

    /** @var Collection<int, OrderPayment> */
    #[ORM\OneToMany(targetEntity: OrderPayment::class, mappedBy: 'order', cascade: ['persist'])]
    private Collection $payments;

    public function __construct(
        #[ORM\Column(length: self::NAME)]
        private string $name,
        #[ORM\Column(length: self::PHONE)]
        private string $phone,
        #[ORM\Column(length: self::EMAIL, nullable: true)]
        private ?string $email,
        #[ORM\Column(length: 16, enumType: Receipt::class)]
        private Receipt $receipt,
        #[ORM\Column(length: self::POINT, nullable: true)]
        private ?string $pointKey,
        #[ORM\Column(length: self::ADDRESS, nullable: true)]
        private ?string $pointAddress,
        #[ORM\Column(length: self::ADDRESS, nullable: true)]
        private ?string $address,
        #[ORM\Column(type: Types::TEXT, nullable: true)]
        private ?string $comment,
        #[ORM\Column(length: self::PAYMENT)]
        private string $payment,
        #[ORM\Column(type: Types::DECIMAL, precision: 12, scale: 2, nullable: true)]
        private ?string $deliveryPrice,
        #[ORM\Column(type: Types::DECIMAL, precision: 12, scale: 2)]
        private string $total,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(onDelete: 'SET NULL')]
        private ?User $buyer = null,
        bool $prepaid = false,
        ?string $key = null,
        #[ORM\Column(type: Types::GUID, nullable: true)]
        private ?string $fulfillmentId = null,
        #[ORM\Column(length: self::CURRENCY, options: ['default' => Money::CURRENCY])]
        private string $currency = Money::CURRENCY,
        #[ORM\Column(length: Hosts::ZONE, nullable: true)]
        private ?string $zone = null,
    ) {
        $this->key = $key ?? self::newKey();
        $this->status = $prepaid ? OrderStatus::AwaitingPayment : OrderStatus::New;
        $this->arrived = now();
        $this->items = new ArrayCollection();
        $this->payments = new ArrayCollection();
    }

    public static function newKey(): string
    {
        return bin2hex(random_bytes(self::KEY / 2));
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getKey(): string
    {
        return $this->key;
    }

    public function getFulfillmentId(): ?string
    {
        return $this->fulfillmentId;
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function getZone(): ?string
    {
        return $this->zone;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getPhone(): string
    {
        return $this->phone;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function getReceipt(): Receipt
    {
        return $this->receipt;
    }

    public function getPointKey(): ?string
    {
        return $this->pointKey;
    }

    public function getPointAddress(): ?string
    {
        return $this->pointAddress;
    }

    public function getAddress(): ?string
    {
        return $this->address;
    }

    public function getComment(): ?string
    {
        return $this->comment;
    }

    public function getPayment(): string
    {
        return $this->payment;
    }

    public function getDeliveryPrice(): ?string
    {
        return $this->deliveryPrice;
    }

    public function getTotal(): string
    {
        return $this->total;
    }

    public function getFromBalance(): string
    {
        return $this->fromBalance;
    }

    public function getDue(): string
    {
        return Money::sub($this->total, $this->fromBalance);
    }

    public function isSplit(): bool
    {
        return Money::isPositive($this->fromBalance) && Money::isPositive($this->getDue());
    }

    /** @return list<int> */
    public function getPaymentIds(): array
    {
        return array_values($this->payments->map(static fn (OrderPayment $payment): int => $payment->getPaymentId())->toArray());
    }

    public function getBuyer(): ?User
    {
        return $this->buyer;
    }

    public function isPaid(): bool
    {
        return $this->paid;
    }

    public function isRefunded(): bool
    {
        return $this->refunded;
    }

    public function getStatus(): OrderStatus
    {
        return $this->status;
    }

    public function isSold(): bool
    {
        return null !== $this->soldAt;
    }

    public function getSoldAt(): ?\DateTimeImmutable
    {
        return $this->soldAt;
    }

    public function isLapsed(): bool
    {
        return $this->lapsed;
    }

    public function getArrived(): \DateTimeImmutable
    {
        return $this->arrived;
    }

    public function getDeadline(): ?\DateTimeImmutable
    {
        return $this->deadline;
    }

    /** @return list<OrderItem> */
    public function getItems(): array
    {
        return array_values($this->items->toArray());
    }

    /** @param Translations $translations */
    public function hold(?Product $product, string $name, ?string $variant, string $price, int $quantity, ?Variant $chosen = null, bool $delivered = true, ?ItemSubject $subject = null, ?string $purchaseId = null, array $translations = []): void
    {
        $item = new OrderItem($this, $product, $name, $variant, $price, $quantity, $chosen, $delivered, $subject?->value, $purchaseId);
        $item->translate($translations);
        $this->items->add($item);
    }

    /**
     * @param array<string, Returned> $returned
     *
     * @return array<int, int>
     */
    public function giveBack(array $returned): array
    {
        $quantities = [];
        foreach ($this->items as $item) {
            $purchase = (string) $item->getPurchaseId();
            $whole = $returned[$purchase] ?? null;
            if (null === $whole) {
                continue;
            }
            $part = $whole->within($item->getQuantity());
            $returned[$purchase] = $whole->without($part);
            $fresh = $item->giveBack($part);
            if ($fresh > 0) {
                $quantities[(int) $item->getId()] = $fresh;
            }
        }

        return $quantities;
    }

    public function bill(int $payment): void
    {
        $this->payments->add(new OrderPayment($this, $payment));
    }

    public function takeFromBalance(string $sum): void
    {
        $this->fromBalance = Money::normalize($sum);
    }

    public function waitUntil(\DateTimeImmutable $deadline): void
    {
        $this->deadline = $deadline;
    }

    public function settle(bool $resume = false): void
    {
        $this->paid = true;
        $this->refunded = false;
        if (OrderStatus::AwaitingPayment === $this->status || ($resume && OrderStatus::Cancelled === $this->status && !$this->isSplit())) {
            $this->status = OrderStatus::New;
        }
        $this->turn();
    }

    public function unsettle(): void
    {
        $this->paid = false;
        if (OrderStatus::Cancelled !== $this->status) {
            $this->status = OrderStatus::AwaitingPayment;
        }
        $this->turn();
    }

    public function cancel(bool $returned, bool $unpaid = false): void
    {
        $this->status = OrderStatus::Cancelled;
        if ($returned) {
            $this->paid = false;
            $this->refunded = true;
        }
        $this->turn();
        $this->lapsed = $unpaid && null !== $this->deadline && $this->deadline <= now();
    }

    public function stage(OrderStatus $status): void
    {
        $this->status = $status;
        $this->turn();
    }

    private function turn(): void
    {
        $sold = OrderStatus::Cancelled !== $this->status && ($this->paid || OrderStatus::Done === $this->status);
        $this->soldAt = $sold ? $this->soldAt ?? now() : null;
        $this->lapsed = $this->lapsed && OrderStatus::Cancelled === $this->status;
    }
}

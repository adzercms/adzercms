<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Listing;

use AdzerCMS\Core\Account\ContactKind;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Opotopo\Order\OrderListener;
use AdzerCMS\Shop\Entity\Order;
use AdzerCMS\Shop\Entity\OrderItem;
use AdzerCMS\Shop\Entity\Product;
use AdzerCMS\Shop\Entity\Variant;
use AdzerCMS\Shop\Orders;
use AdzerCMS\Shop\OrderStatus;
use AdzerCMS\Shop\Receipt;
use AdzerCMS\Shop\Returned;
use AdzerCMS\Shop\Sale\Offer;
use AdzerCMS\Shop\Settlement;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Opotopo\SellerApi\Api\Model\FulfillmentItemDto;
use Opotopo\SellerApi\Api\Model\FulfillmentMethod;
use Opotopo\SellerApi\Api\Model\FulfillmentResponseDto;
use Opotopo\SellerApi\Api\Model\FulfillmentStatus;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class ShopOrders implements OrderListener
{
    public function __construct(
        private EntityManagerInterface $em,
        private Settlement $settlement,
        private Orders $orders,
        private TranslatorInterface $translator,
    ) {
    }

    public function changed(FulfillmentResponseDto $fulfillment): void
    {
        $lines = array_values(array_filter($fulfillment->items, static fn (FulfillmentItemDto $line): bool => str_starts_with((string) $line->sku, ShopListings::PREFIX)));
        $status = self::status($fulfillment, $lines);
        $known = $this->em->getRepository(Order::class)->findOneBy(['fulfillmentId' => $fulfillment->id]);
        if (null === $known && OrderStatus::Cancelled === $status) {
            return;
        }

        $order = $known ?? $this->order($fulfillment, array_values(array_filter($lines, static fn (FulfillmentItemDto $line): bool => null === $line->revokedAt)));
        $returned = [];
        foreach ($lines as $line) {
            $back = self::pieces($line->quantity) - (FulfillmentStatus::CANCELLED === $fulfillment->status ? 0 : self::kept($line));
            $returned[$line->id] = new Returned($back, $back);
        }
        $this->em->wrapInTransaction(function () use ($known, $order, $status, $returned): void {
            if (null === $known) {
                $this->settlement->receive($order);
            }
            $this->settlement->follow($order, $status, $returned);
        });
        if (null === $known) {
            $this->orders->announce($order);
        }
    }

    public function fulfillment(string $purchaseId): ?string
    {
        /** @var list<string> $ids */
        $ids = $this->em->createQueryBuilder()
            ->select('o.fulfillmentId')
            ->from(OrderItem::class, 'i')
            ->join('i.order', 'o')
            ->where('i.purchaseId = :purchase')
            ->setParameter('purchase', $purchaseId, Types::GUID)
            ->setMaxResults(1)
            ->getQuery()->getSingleColumnResult();

        return $ids[0] ?? null;
    }

    /** @param list<FulfillmentItemDto> $lines */
    private static function status(FulfillmentResponseDto $fulfillment, array $lines): OrderStatus
    {
        return match (true) {
            FulfillmentStatus::CANCELLED === $fulfillment->status, array_all($lines, static fn (FulfillmentItemDto $line): bool => 0 === self::kept($line)) => OrderStatus::Cancelled,
            FulfillmentStatus::PENDING === $fulfillment->status => OrderStatus::New,
            FulfillmentStatus::RECEIVED === $fulfillment->status => OrderStatus::Done,
            default => OrderStatus::InProgress,
        };
    }

    private static function kept(FulfillmentItemDto $line): int
    {
        return null === $line->revokedAt ? self::pieces($line->quantity - $line->returnedQuantity) : 0;
    }

    private static function pieces(float $quantity): int
    {
        return (int) ceil($quantity);
    }

    /** @param list<FulfillmentItemDto> $lines */
    private function order(FulfillmentResponseDto $fulfillment, array $lines): Order
    {
        $receipt = match ($fulfillment->method) {
            FulfillmentMethod::SELLER_PICKUP => Receipt::Pickup,
            FulfillmentMethod::COURIER, FulfillmentMethod::CARRIER_DELIVERY, FulfillmentMethod::CARRIER_POINT => Receipt::Delivery,
            default => Receipt::None,
        };
        $place = self::place(match ($fulfillment->method) {
            FulfillmentMethod::SELLER_PICKUP => [$fulfillment->pickupLocationName, $fulfillment->pickupAddressLine],
            FulfillmentMethod::CARRIER_POINT => [$fulfillment->tariffCarrierName, $fulfillment->carrierPointCity, $fulfillment->carrierPointName, $fulfillment->carrierPointAddressLine],
            default => [$fulfillment->tariffCarrierName, $fulfillment->deliveryPostalCode, $fulfillment->deliveryAddressLine],
        });
        $delivery = FulfillmentMethod::COURIER === $fulfillment->method && null !== $fulfillment->deliveryPrice ? Money::fromFloat($fulfillment->deliveryPrice) : null;
        $installation = Money::fromFloat($fulfillment->sellerInstallationAmount ?? 0);

        $order = new Order(
            mb_substr($fulfillment->recipientName ?? $this->translator->trans('shop.listing.buyer'), 0, Order::NAME),
            ContactKind::Phone->normalize($fulfillment->recipientPhone) ?? mb_substr((string) $fulfillment->recipientPhone, 0, Order::PHONE),
            null,
            $receipt,
            null,
            Receipt::Pickup === $receipt ? $place : null,
            Receipt::Delivery === $receipt ? $place : null,
            null === $fulfillment->deliveryComment ? null : mb_substr($fulfillment->deliveryComment, 0, Order::COMMENT),
            $this->translator->trans('core.opotopo.name'),
            $delivery,
            array_reduce($lines, static fn (string $total, FulfillmentItemDto $line): string => Money::add($total, Money::fromFloat($line->amount)), Money::add($delivery ?? '0', $installation)),
            fulfillmentId: $fulfillment->id,
        );

        $products = $this->products($lines);
        foreach ($lines as $line) {
            self::hold($order, $line, $products[self::ids($line)[0]] ?? null);
        }
        if (Money::isPositive($installation)) {
            $order->hold(null, $this->translator->trans('shop.listing.installation'), null, $installation, 1);
        }

        return $order;
    }

    private static function hold(Order $order, FulfillmentItemDto $line, ?Product $product): void
    {
        $id = self::ids($line)[1];
        $variants = $product?->getVariants() ?? [];
        $chosen = array_find($variants, static fn (Variant $variant): bool => null === $id ? $variant->getName() === $line->variantName : $variant->getId() === $id);
        $name = null === $product || (null !== $id && null === $chosen) ? mb_substr((string) $line->title, 0, Product::NAME) : $product->getName();
        $variant = $chosen?->getName() ?? ([] === $variants ? null : $line->variantName);

        $quantity = self::pieces($line->quantity);
        $amount = Money::fromFloat($line->amount);
        $price = Money::divide($amount, $quantity);
        $dearer = Money::toMinorUnits(Money::sub($amount, Money::multiply($price, $quantity)));
        foreach ([[$price, $quantity - $dearer], [Money::add($price, Money::fromMinorUnits(1)), $dearer]] as [$each, $pieces]) {
            if ($pieces > 0) {
                $order->hold($product, $name, null === $variant ? null : mb_substr($variant, 0, Variant::NAME), $each, $pieces, $chosen, purchaseId: $line->id);
            }
        }
    }

    /**
     * @param list<FulfillmentItemDto> $lines
     *
     * @return array<int, Product>
     */
    private function products(array $lines): array
    {
        /** @var array<int, Product> $products */
        $products = $this->em->createQueryBuilder()
            ->select('p')
            ->from(Product::class, 'p', 'p.id')
            ->where('p.id IN (:ids)')
            ->setParameter('ids', array_map(static fn (FulfillmentItemDto $line): int => self::ids($line)[0], $lines), ArrayParameterType::INTEGER)
            ->getQuery()
            ->setFetchMode(Product::class, 'variants', ClassMetadata::FETCH_EAGER)
            ->getResult();

        return $products;
    }

    /** @return array{int, ?int} */
    private static function ids(FulfillmentItemDto $line): array
    {
        return Offer::ids(substr((string) $line->sku, \strlen(ShopListings::PREFIX)));
    }

    /** @param list<?string> $parts */
    private static function place(array $parts): ?string
    {
        $place = implode(', ', array_filter($parts, static fn (?string $part): bool => '' !== trim((string) $part)));

        return '' === $place ? null : mb_substr($place, 0, Order::ADDRESS);
    }
}

<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'shop_order_payment')]
#[ORM\Index(name: 'idx_shop_order_payment_order', columns: ['order_id'])]
class OrderPayment
{
    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'payments')]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Order $order,
        #[ORM\Id]
        #[ORM\Column]
        private int $paymentId,
    ) {
    }

    public function getOrder(): Order
    {
        return $this->order;
    }

    public function getPaymentId(): int
    {
        return $this->paymentId;
    }
}

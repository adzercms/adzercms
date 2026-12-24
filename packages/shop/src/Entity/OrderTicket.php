<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'shop_order_ticket')]
#[ORM\Index(name: 'idx_shop_order_ticket_order', columns: ['order_id'])]
class OrderTicket
{
    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Order $order,
        #[ORM\Id]
        #[ORM\Column]
        private int $ticketId,
    ) {
    }

    public function getOrder(): Order
    {
        return $this->order;
    }

    public function getTicketId(): int
    {
        return $this->ticketId;
    }
}

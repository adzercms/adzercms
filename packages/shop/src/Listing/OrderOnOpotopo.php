<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Listing;

use AdzerCMS\Contracts\Ui\Fragment;
use AdzerCMS\Shop\Entity\Order;
use AdzerCMS\Shop\Place\Places;
use Doctrine\ORM\EntityManagerInterface;

final readonly class OrderOnOpotopo implements Fragment
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function place(): string
    {
        return Places::ADMIN_ORDER;
    }

    public function fragment(?int $subject): ?array
    {
        $id = null === $subject ? null : $this->em->find(Order::class, $subject)?->getFulfillmentId();

        return null === $id ? null : ['template' => '@Shop/admin/_opotopo.html.twig', 'context' => ['id' => $id]];
    }
}

<?php

declare(strict_types=1);

namespace AdzerCMS\Stock;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Shop\Entity\Order;
use AdzerCMS\Shop\ItemsReturned;
use AdzerCMS\Shop\OrderCancelled;
use AdzerCMS\Shop\OrderRefused;
use AdzerCMS\Shop\OrderResumed;
use AdzerCMS\Shop\OrderTaken;
use AdzerCMS\Shop\Sale\Offer;
use AdzerCMS\Stock\Entity\Hold;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

use function Symfony\Component\Translation\t;

final readonly class StockKeeper
{
    public function __construct(private EntityManagerInterface $em, private Levels $levels)
    {
    }

    #[AsEventListener(OrderTaken::class)]
    #[AsEventListener(OrderResumed::class)]
    public function take(OrderTaken|OrderResumed $event): void
    {
        $sold = [];
        $products = [];
        foreach ($event->order->getItems() as $item) {
            $product = $item->getProduct();
            if (null !== $product && (null === $item->getVariant() || null !== $item->getChosen())) {
                $sold[Offer::join((int) $product->getId(), $item->getChosen()?->getId())][] = $item;
                $products[] = $product;
            }
        }

        foreach ($this->levels->of($products) as $key => $level) {
            foreach ($sold[$key] ?? [] as $item) {
                if ($event->byPayment) {
                    $this->levels->add($level, -$item->getQuantity());
                } elseif (!$this->levels->take($level, $item->getQuantity())) {
                    throw new OrderRefused(new Refusal(t('stock.refusal.short', ['name' => $item->title()])));
                }
                $this->em->persist(new Hold($item, $level, $item->getQuantity()));
            }
        }
        $this->em->flush();
    }

    #[AsEventListener]
    public function release(OrderCancelled $event): void
    {
        foreach ($this->holds($event->order) as $hold) {
            $this->levels->add($hold->getLevel(), $hold->getQuantity());
            $this->em->remove($hold);
        }
        $this->em->flush();
    }

    #[AsEventListener]
    public function giveBack(ItemsReturned $event): void
    {
        foreach ($this->holds($event->order) as $hold) {
            $this->levels->add($hold->getLevel(), $hold->release($event->quantities[(int) $hold->getItem()->getId()] ?? 0));
        }
        $this->em->flush();
    }

    /** @return list<Hold> */
    private function holds(Order $order): array
    {
        return $this->em->getRepository(Hold::class)->findBy(['item' => $order->getItems()], ['level' => 'ASC']);
    }
}

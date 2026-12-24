<?php

declare(strict_types=1);

namespace AdzerCMS\Stock;

use AdzerCMS\Contracts\Refusal;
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

        $byPayment = $event instanceof OrderResumed && $event->byPayment;
        foreach ($this->levels->of($products) as $key => $level) {
            foreach ($sold[$key] ?? [] as $item) {
                if ($byPayment) {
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
        $holds = $this->em->getRepository(Hold::class)->findBy(['item' => $event->order->getItems()], ['level' => 'ASC']);
        foreach ($holds as $hold) {
            $this->levels->add($hold->getLevel(), $hold->getQuantity());
            $this->em->remove($hold);
        }
        $this->em->flush();
    }
}

<?php

declare(strict_types=1);

namespace AdzerCMS\Stock;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Shop\Entity\Order;
use AdzerCMS\Shop\ItemsReturned;
use AdzerCMS\Shop\OffersChanged;
use AdzerCMS\Shop\OrderCancelled;
use AdzerCMS\Shop\OrderRefused;
use AdzerCMS\Shop\OrderResumed;
use AdzerCMS\Shop\OrderTaken;
use AdzerCMS\Shop\Sale\Offer;
use AdzerCMS\Stock\Entity\Hold;
use AdzerCMS\Stock\Entity\Level;
use Doctrine\ORM\EntityManagerInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

use function Symfony\Component\Translation\t;

final readonly class StockKeeper
{
    public function __construct(private EntityManagerInterface $em, private Levels $levels, private EventDispatcherInterface $events)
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

        $levels = array_intersect_key($this->levels->of($products), $sold);
        foreach ($levels as $key => $level) {
            foreach ($sold[$key] as $item) {
                if ($event->byPayment) {
                    $this->levels->add($level, -$item->getQuantity());
                } elseif (!$this->levels->take($level, $item->getQuantity())) {
                    throw new OrderRefused(new Refusal(t('stock.refusal.short', ['name' => $item->title()])));
                }
                $this->em->persist(new Hold($item, $level, $item->getQuantity()));
            }
        }
        $this->em->flush();
        $this->tell($levels);
    }

    #[AsEventListener]
    public function release(OrderCancelled $event): void
    {
        if (!$event->restocked) {
            return;
        }

        $holds = $this->holds($event->order);
        foreach ($holds as $hold) {
            $this->levels->add($hold->getLevel(), $hold->getQuantity());
            $this->em->remove($hold);
        }
        $this->em->flush();
        $this->tell(self::levels($holds));
    }

    #[AsEventListener]
    public function giveBack(ItemsReturned $event): void
    {
        $holds = $this->holds($event->order);
        foreach ($holds as $hold) {
            $this->levels->add($hold->getLevel(), $hold->release($event->quantities[(int) $hold->getItem()->getId()] ?? 0));
        }
        $this->em->flush();
        $this->tell(self::levels($holds));
    }

    /** @param array<Level> $levels */
    private function tell(array $levels): void
    {
        $keys = array_values(array_unique(array_map(static fn (Level $level): string => $level->key(), $levels)));
        if ([] !== $keys) {
            $this->events->dispatch(new OffersChanged($keys));
        }
    }

    /**
     * @param list<Hold> $holds
     *
     * @return list<Level>
     */
    private static function levels(array $holds): array
    {
        return array_map(static fn (Hold $hold): Level => $hold->getLevel(), $holds);
    }

    /** @return list<Hold> */
    private function holds(Order $order): array
    {
        return $this->em->getRepository(Hold::class)->findBy(['item' => $order->getItems()], ['level' => 'ASC']);
    }
}

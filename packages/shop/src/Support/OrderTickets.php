<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Support;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Contracts\Ui\Fragment;
use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Shop\Entity\Order;
use AdzerCMS\Shop\Entity\OrderTicket;
use AdzerCMS\Shop\OrderContact;
use AdzerCMS\Shop\Place\Places;
use AdzerCMS\Support\Entity\Ticket;
use AdzerCMS\Support\Repository\TicketRepository;
use AdzerCMS\Support\TicketSubject;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsEntityListener;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Events;
use Symfony\Component\HttpFoundation\Request;
use Twig\Environment;

use function Symfony\Component\Translation\t;

#[AsEntityListener(event: Events::preRemove, method: 'dropped', entity: Ticket::class)]
final readonly class OrderTickets implements TicketSubject, Fragment
{
    private const int OFFERED = 20;

    public function __construct(
        private EntityManagerInterface $em,
        private TicketRepository $tickets,
        private Environment $twig,
    ) {
    }

    public function field(User $user, Request $request): ?string
    {
        $orders = $this->em->getRepository(Order::class)->findBy(['buyer' => $user], ['id' => 'DESC'], self::OFFERED);
        $chosen = $this->chosen($user, $request);
        if (null !== $chosen && !\in_array($chosen, $orders, true)) {
            $orders[] = $chosen;
        }

        return [] === $orders ? null : $this->twig->render('@Shop/support/_order_field.html.twig', [
            'field' => OrderContact::FIELD,
            'orders' => $orders,
            'chosen' => $chosen,
        ]);
    }

    public function check(User $user, Request $request): ?Refusal
    {
        return '' !== self::number($request) && null === $this->chosen($user, $request)
            ? new Refusal(t('shop.refusal.foreign_order'))
            : null;
    }

    public function attach(Ticket $ticket, Request $request): void
    {
        $order = $this->chosen($ticket->getUser(), $request);
        if (null !== $order) {
            $this->em->persist(new OrderTicket($order, (int) $ticket->getId()));
            $this->em->flush();
        }
    }

    public function link(Ticket $ticket, User $viewer): ?string
    {
        $order = $this->em->find(OrderTicket::class, (int) $ticket->getId())?->getOrder();

        return null === $order ? null : $this->twig->render('@Shop/support/_order_link.html.twig', [
            'order' => $order,
            'staff' => Role::Admin === $viewer->getRole(),
        ]);
    }

    public function dropped(Ticket $ticket): void
    {
        $this->em->createQueryBuilder()
            ->delete(OrderTicket::class, 't')
            ->where('t.ticketId = :ticket')
            ->setParameter('ticket', $ticket->getId())
            ->getQuery()->execute();
    }

    public function place(): string
    {
        return Places::ADMIN_ORDER;
    }

    public function fragment(?int $subject): ?array
    {
        $ids = array_map(
            static fn (OrderTicket $ticket): int => $ticket->getTicketId(),
            $this->em->getRepository(OrderTicket::class)->findBy(['order' => $subject], ['ticketId' => 'DESC']),
        );
        $tickets = $this->tickets->byIds($ids);

        return [] === $tickets ? null : ['template' => '@Shop/support/_order_tickets.html.twig', 'context' => [
            'tickets' => $tickets,
        ]];
    }

    private function chosen(User $user, Request $request): ?Order
    {
        $number = self::number($request);

        return ctype_digit($number) ? $this->em->getRepository(Order::class)->findOneBy(['id' => (int) $number, 'buyer' => $user]) : null;
    }

    private static function number(Request $request): string
    {
        return trim($request->request->getString(OrderContact::FIELD, $request->query->getString(OrderContact::FIELD)));
    }
}

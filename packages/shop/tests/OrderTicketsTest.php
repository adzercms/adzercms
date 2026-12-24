<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Tests;

use AdzerCMS\Shop\Entity\Order;
use AdzerCMS\Shop\Entity\OrderTicket;
use AdzerCMS\Shop\OrderContact;
use AdzerCMS\Support\Entity\Ticket;
use AdzerCMS\Support\Tickets;
use PHPUnit\Framework\Attributes\Group;

final class OrderTicketsTest extends ShopTestCase
{
    private const FORM = 'form[enctype="multipart/form-data"]';

    #[Group('ACMS-SHOP-0321')]
    #[Group('ACMS-SHOP-0322')]
    #[Group('ACMS-SUP-0038')]
    #[Group('ACMS-US-0042')]
    #[Group('ACMS-US-0043')]
    public function testBuyerContactsSupportFromTheOrderAndBothSidesReachItFromTheTicket(): void
    {
        $buyer = $this->record('79990000021');
        $order = $this->sell($this->product($this->category('Посуда'), 'Кружка'), buyer: $buyer);
        $this->client->loginUser($buyer);

        $form = $this->client->click($this->client->request('GET', self::page($order))->selectLink(self::phrase('shop.order.contact'))->link())->filter(self::FORM)->form();
        $title = self::phrase('shop.order.title', ['number' => $order->getId()]);
        $filled = $form->getPhpValues();
        self::assertSame([$title, (string) $order->getId()], [$filled['subject'], $filled[OrderContact::FIELD]]);
        $this->client->submit($form, ['body' => 'Не открывается файл']);

        $ticket = $this->em->getRepository(Ticket::class)->findOneBy(['user' => $buyer]) ?? self::fail('no ticket was opened');
        $page = \sprintf('/support/%d', $ticket->getId());
        self::assertCount(1, $this->client->request('GET', $page)->filter(\sprintf('.ticket-side a[href="%s"]', self::page($order))), 'the ticket leads the buyer to the order');

        $this->signInOwner();
        $admin = '/admin/shop/orders/'.$order->getId();
        self::assertCount(1, $this->client->request('GET', $page)->filter(\sprintf('.ticket-side a[href="%s"]', $admin)), 'the ticket leads the owner to the order');
        self::assertSame($title, $this->client->request('GET', $admin)->filter(\sprintf('a[href="%s"]', $page))->text());

        self::service(Tickets::class)->drop($this->reread($ticket));
        self::assertSame(0, $this->em->getRepository(OrderTicket::class)->count([]), 'a dropped ticket leaves the order');
    }

    #[Group('ACMS-SHOP-0321')]
    #[Group('ACMS-SHOP-0322')]
    #[Group('ACMS-US-0042')]
    public function testOrderOfAnotherBuyerIsNotContactedNorPicked(): void
    {
        $order = $this->sell($this->product($this->category('Посуда'), 'Кружка'), buyer: $this->record('79990000021'));
        $contact = self::phrase('shop.order.contact');
        self::assertCount(0, $this->client->request('GET', self::page($order))->selectLink($contact), 'a guest has no account to write from');
        $stranger = $this->record('79990000022');
        $this->sell($this->product($this->category('Мебель'), 'Стол'), buyer: $stranger);
        $this->client->loginUser($stranger);
        self::assertCount(0, $this->client->request('GET', self::page($order))->selectLink($contact));

        $filled = $this->client->request('GET', '/support/new?'.OrderContact::FIELD.'='.$order->getId())->filter(self::FORM)->form()->getPhpValues();
        self::assertSame('', $filled[OrderContact::FIELD]);
        $this->client->request('POST', '/support/new', [...$filled, 'subject' => 'Заказ', 'body' => 'Чужой', OrderContact::FIELD => (string) $order->getId()]);

        self::assertSelectorTextContains('.toast-error', self::phrase('shop.refusal.foreign_order'));
        self::assertSame(0, $this->em->getRepository(Ticket::class)->count(['user' => $stranger]));
    }

    private static function page(Order $order): string
    {
        return '/shop/order/'.$order->getKey();
    }
}

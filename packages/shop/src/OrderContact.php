<?php

declare(strict_types=1);

namespace AdzerCMS\Shop;

use AdzerCMS\Shop\Entity\Order;
use AdzerCMS\Support\Tickets;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Attribute\AsTwigFunction;

final readonly class OrderContact
{
    public const string FIELD = 'order';

    public function __construct(
        private Security $security,
        private UrlGeneratorInterface $urls,
        private TranslatorInterface $translator,
        private ?Tickets $tickets = null,
    ) {
    }

    #[AsTwigFunction('order_contact')]
    public function address(Order $order): ?string
    {
        if (null === $this->tickets || null === $order->getBuyer() || $order->getBuyer() !== $this->security->getUser()) {
            return null;
        }

        return $this->urls->generate('support_ticket_new', [
            self::FIELD => $order->getId(),
            'subject' => $this->translator->trans('shop.order.title', ['number' => $order->getId()]),
        ]);
    }
}

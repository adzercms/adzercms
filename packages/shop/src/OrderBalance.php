<?php

declare(strict_types=1);

namespace AdzerCMS\Shop;

use AdzerCMS\Balance\Controller\Cabinet\BalanceController;
use AdzerCMS\Balance\Spending;
use AdzerCMS\Balance\Subject;
use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Shop\Entity\Order;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

use function Symfony\Component\Translation\t;

final readonly class OrderBalance
{
    public function __construct(
        private EntityManagerInterface $em,
        private TranslatorInterface $translator,
        private ShopSettings $settings,
        private OrderReceipts $receipts,
        private ?Spending $spending = null,
    ) {
    }

    public function choice(?User $user, string $least): ?PaymentChoice
    {
        if (null === $this->spending || null === $user || !$this->settings->balance()) {
            return null;
        }
        $available = $this->spending->available($user);

        return Money::compare($available, $least) >= 0
            ? new PaymentChoice(PaymentMethod::Balance, null, t('shop.payment.balance_left', ['sum' => Money::precise($available)]))
            : null;
    }

    public function closed(): ?Refusal
    {
        return $this->settings->balance() ? new Refusal(t('shop.refusal.balance'), BalanceController::PAGE) : null;
    }

    public function shortage(User $payer, string $total): ?Refusal
    {
        return $this->spending?->shortage($payer, $total);
    }

    public function pay(Order $order, User $payer): ?Refusal
    {
        return null === $this->spending ? new Refusal(t('shop.refusal.balance_off')) : $this->spending->spend($payer, OrderEntry::Purchase, $order->getTotal(), function () use ($order): Subject {
            $order->settle();
            $this->em->persist($order);
            $this->em->flush();

            return new Subject((int) $order->getId(), $this->translator->trans('shop.order.title', ['number' => $order->getId()]));
        });
    }

    public function refund(Order $order): ?Refusal
    {
        $payer = $order->getPayer();
        if (null === $this->spending || null === $payer) {
            return new Refusal(t('shop.refusal.balance_off'));
        }

        $this->spending->refund($payer, OrderEntry::Purchase, $order->getTotal(), function () use ($order): ?Subject {
            $this->em->refresh($order, LockMode::PESSIMISTIC_WRITE);
            if ($order->isRefunded()) {
                return null;
            }
            $this->receipts->reopen($order, true);
            $order->refund();
            $this->em->flush();

            return new Subject((int) $order->getId(), $this->translator->trans('shop.ledger.refund', ['number' => $order->getId()]));
        });

        return null;
    }
}

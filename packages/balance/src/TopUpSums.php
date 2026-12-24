<?php

declare(strict_types=1);

namespace AdzerCMS\Balance;

use AdzerCMS\Balance\Entity\TopUpSum;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Payments\Entity\Payment;
use AdzerCMS\Payments\PaymentService;
use Doctrine\ORM\EntityManagerInterface;

// ACMS-BAL-0020
final readonly class TopUpSums
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function keep(Payment $payment, string $sum, string $currency): void
    {
        $this->em->persist(new TopUpSum($payment, $sum, $currency));
        $this->em->flush();
    }

    /** @return array{amount: string, currency: string} */
    public function credited(Payment $payment): array
    {
        $kept = $this->em->find(TopUpSum::class, $payment->getId());

        return null === $kept
            ? ['amount' => $payment->getAmount(), 'currency' => Money::CURRENCY]
            : ['amount' => PaymentService::share($payment, $kept->getAmount()), 'currency' => $kept->getCurrency()];
    }
}

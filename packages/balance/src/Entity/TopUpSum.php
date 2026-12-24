<?php

declare(strict_types=1);

namespace AdzerCMS\Balance\Entity;

use AdzerCMS\Payments\Entity\Payment;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

// ACMS-BAL-0020
#[ORM\Entity]
#[ORM\Table(name: 'top_up_sum')]
class TopUpSum
{
    public function __construct(
        #[ORM\Id]
        #[ORM\OneToOne]
        #[ORM\JoinColumn(onDelete: 'CASCADE')]
        private Payment $payment,
        #[ORM\Column(type: Types::DECIMAL, precision: 12, scale: 2)]
        private string $amount,
        #[ORM\Column(length: 3)]
        private string $currency,
    ) {
    }

    public function getPayment(): Payment
    {
        return $this->payment;
    }

    public function getAmount(): string
    {
        return $this->amount;
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }
}

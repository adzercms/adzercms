<?php

declare(strict_types=1);

namespace AdzerCMS\Balance\Entity;

use AdzerCMS\Core\Ui\Money;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

// ACMS-BAL-0018
#[ORM\Entity]
#[ORM\Table(name: 'account_balance')]
#[ORM\UniqueConstraint(name: 'uniq_account_balance_currency', columns: ['user_id', 'currency'])]
class AccountBalance
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 12, scale: 2)]
    private string $amount = '0.00';

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $lastPaymentAt = null;

    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'balances')]
        #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'user_id', nullable: false, onDelete: 'CASCADE')]
        private BalanceAccount $account,
        #[ORM\Column(length: 3)]
        private string $currency,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAccount(): BalanceAccount
    {
        return $this->account;
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function getAmount(): string
    {
        return $this->amount;
    }

    public function shift(string $delta): void
    {
        $this->amount = Money::add($this->amount, $delta);
    }

    public function getLastPaymentAt(): ?\DateTimeImmutable
    {
        return $this->lastPaymentAt;
    }

    public function paidAt(?\DateTimeImmutable $moment): void
    {
        $this->lastPaymentAt = $moment;
    }
}

<?php

declare(strict_types=1);

namespace AdzerCMS\Balance\Entity;

use AdzerCMS\Balance\Repository\BalanceAccountRepository;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Ui\Money;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: BalanceAccountRepository::class)]
#[ORM\Table(name: 'balance_account')]
class BalanceAccount
{
    public const NUMBER_PREFIX = 'u';

    #[ORM\Id]
    #[ORM\OneToOne]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    private User $user;

    #[ORM\Column(length: 32, unique: true)]
    private string $number;

    #[ORM\Column(type: Types::DECIMAL, precision: 12, scale: 2)]
    private string $balance = '0.00';

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $lastPaymentAt = null;

    public function __construct(User $user, string $number)
    {
        $this->user = $user;
        $this->number = $number;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getNumber(): string
    {
        return $this->number;
    }

    public function renumber(string $number): self
    {
        $this->number = $number;

        return $this;
    }

    public function getBalance(): string
    {
        return $this->balance;
    }

    public function shift(string $delta): self
    {
        $this->balance = Money::add($this->balance, $delta);

        return $this;
    }

    public function getLastPaymentAt(): ?\DateTimeImmutable
    {
        return $this->lastPaymentAt;
    }

    public function paidAt(?\DateTimeImmutable $moment): self
    {
        $this->lastPaymentAt = $moment;

        return $this;
    }
}

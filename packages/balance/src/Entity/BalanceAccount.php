<?php

declare(strict_types=1);

namespace AdzerCMS\Balance\Entity;

use AdzerCMS\Balance\Repository\BalanceAccountRepository;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Ui\Money;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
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

    /** @var Collection<string, AccountBalance> */
    #[ORM\OneToMany(targetEntity: AccountBalance::class, mappedBy: 'account', cascade: ['persist', 'remove'], indexBy: 'currency')]
    private Collection $balances;

    public function __construct(User $user, string $number)
    {
        $this->user = $user;
        $this->number = $number;
        $this->balances = new ArrayCollection();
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

    public function getBalance(string $currency = Money::CURRENCY): string
    {
        return $this->balances->get($currency)?->getAmount() ?? '0.00';
    }

    /** @return array<string, string> */
    public function getBalances(): array
    {
        $balances = [];
        foreach ($this->balances as $balance) {
            if (!Money::isZero($balance->getAmount())) {
                $balances[$balance->getCurrency()] = $balance->getAmount();
            }
        }
        ksort($balances);

        return $balances;
    }

    public function shift(string $delta, string $currency = Money::CURRENCY): self
    {
        $this->in($currency)->shift($delta);

        return $this;
    }

    public function getLastPaymentAt(string $currency = Money::CURRENCY): ?\DateTimeImmutable
    {
        return $this->balances->get($currency)?->getLastPaymentAt();
    }

    public function getLatestPaymentAt(): ?\DateTimeImmutable
    {
        return array_reduce($this->balances->getValues(), static fn (?\DateTimeImmutable $latest, AccountBalance $balance): ?\DateTimeImmutable => max($latest, $balance->getLastPaymentAt()));
    }

    public function paidAt(?\DateTimeImmutable $moment, string $currency = Money::CURRENCY): self
    {
        $this->in($currency)->paidAt($moment);

        return $this;
    }

    private function in(string $currency): AccountBalance
    {
        $balance = $this->balances->get($currency);
        if (null === $balance) {
            $balance = new AccountBalance($this, $currency);
            $this->balances->set($currency, $balance);
        }

        return $balance;
    }
}

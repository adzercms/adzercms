<?php

declare(strict_types=1);

namespace AdzerCMS\Balance;

use AdzerCMS\Balance\Entity\BalanceAccount;
use AdzerCMS\Balance\Repository\BalanceAccountRepository;
use AdzerCMS\Core\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsEntityListener;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Events;

#[AsEntityListener(event: Events::prePersist, method: 'open', entity: User::class)]
final class BalanceAccounts
{
    /** @var \WeakMap<User, BalanceAccount> */
    private \WeakMap $opened;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly BalanceAccountRepository $accounts,
    ) {
        $this->opened = new \WeakMap();
    }

    public function open(User $user): BalanceAccount
    {
        $issued = [];
        foreach ($this->opened as $opened) {
            if ($this->em->contains($opened)) {
                $issued[] = $opened->getNumber();
            }
        }
        $account = new BalanceAccount($user, $this->accounts->nextNumber($issued));
        $this->em->persist($account);
        $this->opened[$user] = $account;

        return $account;
    }

    public function of(User $user): BalanceAccount
    {
        $opened = $this->opened[$user] ?? null;

        return (null !== $opened && $this->em->contains($opened) ? $opened : null)
            ?? $this->accounts->together((int) $user->getId())
            ?? $this->late($user);
    }

    public function lock(User $user): BalanceAccount
    {
        $account = $this->of($user);
        $this->accounts->lock($account);

        return $account;
    }

    public function findByNumber(string $number): ?User
    {
        return $this->accounts->findByNumber($number);
    }

    public function number(User $user): string
    {
        return $this->of($user)->getNumber();
    }

    private function late(User $user): BalanceAccount
    {
        $account = $this->open($user);
        $this->em->flush();

        return $account;
    }
}

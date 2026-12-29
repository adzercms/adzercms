<?php

declare(strict_types=1);

namespace AdzerCMS\Balance;

use AdzerCMS\Balance\Controller\Cabinet\BalanceController;
use AdzerCMS\Balance\Entity\LedgerEntry;
use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Account\AccountPolicy;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Repository\UserRepository;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Payments\Entity\Payment;
use Doctrine\ORM\EntityManagerInterface;

use function Symfony\Component\Translation\t;

final readonly class BalancePolicy implements AccountPolicy
{
    public function __construct(
        private EntityManagerInterface $em,
        private BalanceAccounts $accounts,
        private UserRepository $users,
    ) {
    }

    public function registration(): bool
    {
        return false;
    }

    public function registered(User $user): void
    {
    }

    public function deletion(): bool
    {
        return false;
    }

    public function deletionRefusal(User $user): ?Refusal
    {
        $balances = $this->accounts->of($user)->getBalances();

        return match (true) {
            [] === $balances => null,
            array_any($balances, static fn (string $balance): bool => !Money::isPositive($balance)) => new Refusal(t('balance.refusal.has_debt'), BalanceController::PAGE),
            default => new Refusal(t('balance.refusal.has_balance'), BalanceController::PAGE),
        };
    }

    public function removalRefusals(User ...$users): array
    {
        return array_fill_keys($this->users->referred(LedgerEntry::class, ...$users), new Refusal(t('balance.refusal.archive_only')));
    }

    public function archived(User $user): void
    {
    }

    public function changed(User $user): void
    {
    }

    public function removing(User $user): ?Refusal
    {
        $account = $this->accounts->of($user);
        $this->em->createQuery(\sprintf('DELETE FROM %s p WHERE p.payer = :payer', Payment::class))
            ->setParameter('payer', $account->getNumber())
            ->execute();
        $this->em->remove($account);

        return null;
    }
}

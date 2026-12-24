<?php

declare(strict_types=1);

namespace AdzerCMS\Balance;

use AdzerCMS\Balance\Entity\BalanceAccount;
use AdzerCMS\Balance\Entity\LedgerEntry;
use AdzerCMS\Balance\Repository\LedgerEntryRepository;
use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Payments\Entity\Payment;
use Doctrine\ORM\EntityManagerInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

use function Symfony\Component\Translation\t;

final readonly class Ledger
{
    public function __construct(
        private EntityManagerInterface $em,
        private LedgerEntryRepository $entries,
        private BalanceAccounts $accounts,
        private Kinds $kinds,
        private EventDispatcherInterface $events,
    ) {
    }

    public function lock(User $user): BalanceAccount
    {
        return $this->accounts->lock($user);
    }

    public function record(User $user, LedgerKind $kind, string $amount, string $description, ?\DateTimeImmutable $at = null, ?int $subject = null, string $currency = Money::CURRENCY): LedgerEntry
    {
        return $this->em->wrapInTransaction(fn (): LedgerEntry => $this->write(new LedgerEntry($user, $kind, $amount, $description, $at, subject: $subject, currency: $currency)));
    }

    public function append(LedgerEntry $entry, string $amount, string $tail): LedgerEntry
    {
        return $this->em->wrapInTransaction(function () use ($entry, $amount, $tail): LedgerEntry {
            $account = $this->lock($entry->getUser());
            $held = $this->entries->reread($entry) ?? throw new \LogicException(\sprintf('movement %d is gone', $entry->getId()));
            $this->move($account, $held->add($amount, $tail), $amount);

            return $held;
        });
    }

    public function credit(User $user, string $amount, string $description, ?Payment $payment = null, string $currency = Money::CURRENCY): LedgerEntry
    {
        return $this->em->wrapInTransaction(function () use ($user, $amount, $description, $payment, $currency): LedgerEntry {
            $entry = $this->write(new LedgerEntry($user, EntryKind::Payment, $amount, $description, payment: $payment, currency: $currency));
            $this->events->dispatch(new BalanceCrediting($entry));

            return $entry;
        });
    }

    public function revoke(LedgerEntry $entry): void
    {
        $this->em->wrapInTransaction(function () use ($entry): void {
            $this->move($this->lock($entry->getUser()), $entry, Money::sub('0', $entry->getAmount()), $entry);
            $this->events->dispatch(new BalanceRevoking($entry));
            $this->em->remove($entry);
        });
    }

    public function carryover(User $user, string $amount, string $description, \DateTimeImmutable $at): LedgerEntry
    {
        $entry = new LedgerEntry($user, EntryKind::Carryover, $amount, $description, $at);
        $this->em->persist($entry);
        $this->em->flush();

        return $entry;
    }

    public function operator(User $user, LedgerKind $kind, string $amount, string $description, \DateTimeImmutable $at, string $currency = Money::CURRENCY): LedgerEntry
    {
        $entry = $this->em->wrapInTransaction(fn (): LedgerEntry => $this->write(new LedgerEntry($user, $kind, $amount, $description, $at, manual: true, currency: $currency)));
        $this->events->dispatch(new BalanceAdjusted($user));

        return $entry;
    }

    public function amend(LedgerEntry $entry, string $amount, string $description, \DateTimeImmutable $at): ?Refusal
    {
        return $this->rework($entry, function (BalanceAccount $account, LedgerEntry $held) use ($amount, $description, $at): void {
            $delta = Money::sub($amount, $held->getAmount());
            $this->move($account, $held->amend($amount, $description, $at), $delta);
        });
    }

    public function withdraw(LedgerEntry $entry): ?Refusal
    {
        return $this->rework($entry, function (BalanceAccount $account, LedgerEntry $held): void {
            $this->move($account, $held, Money::sub('0', $held->getAmount()), $held);
            $this->em->remove($held);
        });
    }

    /** @param \Closure(BalanceAccount, LedgerEntry): void $rework */
    private function rework(LedgerEntry $entry, \Closure $rework): ?Refusal
    {
        if (!$entry->isManual()) {
            return new Refusal(t('balance.refusal.automatic'));
        }

        $user = $entry->getUser();
        $refusal = $this->em->wrapInTransaction(function () use ($entry, $user, $rework): ?Refusal {
            $account = $this->lock($user);
            $held = $this->entries->reread($entry);
            if (null === $held) {
                return new Refusal(t('balance.refusal.gone'));
            }
            $rework($account, $held);

            return null;
        });

        if (null === $refusal) {
            $this->events->dispatch(new BalanceAdjusted($user));
        }

        return $refusal;
    }

    private function write(LedgerEntry $entry): LedgerEntry
    {
        $account = $this->lock($entry->getUser());
        $this->em->persist($entry);
        $this->move($account, $entry, $entry->getAmount());

        return $entry;
    }

    private function move(BalanceAccount $account, LedgerEntry $entry, string $delta, ?LedgerEntry $leaving = null): void
    {
        if ($this->kinds->of($entry->getKind())->counted()) {
            $account->shift($delta, $entry->getCurrency());
        }
        $this->em->flush();

        if (EntryKind::Payment->key() === $entry->getKind()) {
            $account->paidAt($this->entries->lastPayment($account->getUser(), $entry->getCurrency(), $leaving), $entry->getCurrency());
            $this->em->flush();
        }
    }
}

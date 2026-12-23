<?php

declare(strict_types=1);

namespace AdzerCMS\Balance;

use AdzerCMS\Balance\Controller\Cabinet\BalanceController;
use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Ui\Money;
use Doctrine\ORM\EntityManagerInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

use function Symfony\Component\Translation\t;

final readonly class Spending
{
    /** @param iterable<Reserve> $reserves */
    public function __construct(
        private EntityManagerInterface $em,
        private Ledger $ledger,
        private BalanceAccounts $accounts,
        private EventDispatcherInterface $events,
        #[AutowireIterator(Reserve::class)]
        private iterable $reserves,
    ) {
    }

    public function available(User $user): string
    {
        $free = $this->accounts->of($user)->getBalance();
        foreach ($this->reserves as $reserve) {
            $free = Money::sub($free, $reserve->heldOf($user));
        }

        return $free;
    }

    public function shortage(User $user, string $amount): ?Refusal
    {
        $short = Money::sub($amount, $this->available($user));

        return Money::isPositive($short)
            ? new Refusal(t('balance.refusal.short', ['sum' => Money::precise($short)]), BalanceController::PAGE, ['amount' => Money::plain($short)])
            : null;
    }

    /**
     * @param \Closure(): Subject     $purchase
     * @param (\Closure(): void)|null $spent
     */
    public function spend(User $user, LedgerKind $kind, string $amount, \Closure $purchase, ?\Closure $spent = null): ?Refusal
    {
        $refusal = $this->em->wrapInTransaction(function () use ($user, $kind, $amount, $purchase, $spent): ?Refusal {
            $this->ledger->lock($user);
            $refusal = $this->shortage($user, $amount);
            if (null === $refusal) {
                $subject = $purchase();
                $this->ledger->record($user, $kind, Money::sub('0', $amount), $subject->description, subject: $subject->id);
                if (null !== $spent) {
                    $spent();
                }
            }

            return $refusal;
        });
        if (null === $refusal) {
            $this->events->dispatch(new BalanceAdjusted($user));
        }

        return $refusal;
    }

    /** @param \Closure(): ?Subject $return */
    public function refund(User $user, LedgerKind $kind, string $amount, \Closure $return): void
    {
        $returned = $this->em->wrapInTransaction(function () use ($user, $kind, $amount, $return): bool {
            $this->ledger->lock($user);
            $subject = $return();
            if (null === $subject) {
                return false;
            }
            $this->ledger->record($user, $kind, $amount, $subject->description, subject: $subject->id);

            return true;
        });
        if ($returned) {
            $this->events->dispatch(new BalanceAdjusted($user));
        }
    }
}

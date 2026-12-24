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

    public function available(User $user, string $currency = Money::CURRENCY): string
    {
        $free = $this->accounts->of($user)->getBalance($currency);
        foreach ($this->reserves as $reserve) {
            $free = Money::sub($free, $reserve->heldOf($user, $currency));
        }

        return $free;
    }

    public function shortage(User $user, string $amount, string $currency = Money::CURRENCY): ?Refusal
    {
        $short = Money::sub($amount, $this->available($user, $currency));

        return Money::isPositive($short)
            ? new Refusal(t('balance.refusal.short', ['sum' => Money::precise($short, $currency)]), BalanceController::PAGE, ['amount' => Money::plain($short)])
            : null;
    }

    /**
     * @param \Closure(): Subject     $purchase
     * @param (\Closure(): void)|null $spent
     */
    public function spend(User $user, LedgerKind $kind, string $amount, \Closure $purchase, ?\Closure $spent = null, string $currency = Money::CURRENCY): ?Refusal
    {
        $refusal = $this->em->wrapInTransaction(function () use ($user, $kind, $amount, $purchase, $spent, $currency): ?Refusal {
            $this->ledger->lock($user);
            $refusal = $this->shortage($user, $amount, $currency);
            if (null === $refusal) {
                $subject = $purchase();
                $this->ledger->record($user, $kind, Money::sub('0', $amount), $subject->description, subject: $subject->id, currency: $currency);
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
    public function refund(User $user, LedgerKind $kind, string $amount, \Closure $return, string $currency = Money::CURRENCY): void
    {
        $returned = $this->em->wrapInTransaction(function () use ($user, $kind, $amount, $return, $currency): bool {
            $this->ledger->lock($user);
            $subject = $return();
            if (null === $subject) {
                return false;
            }
            $this->ledger->record($user, $kind, $amount, $subject->description, subject: $subject->id, currency: $currency);

            return true;
        });
        if ($returned) {
            $this->events->dispatch(new BalanceAdjusted($user));
        }
    }
}

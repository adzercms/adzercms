<?php

declare(strict_types=1);

namespace AdzerCMS\Payments;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Payments\Entity\Payment;
use AdzerCMS\Payments\Repository\PaymentRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

use function Symfony\Component\Translation\t;

final readonly class OwnerPayments
{
    public function __construct(
        private PaymentService $payments,
        private PaymentRepository $repository,
        private EntityManagerInterface $em,
        private UrlGeneratorInterface $urls,
    ) {
    }

    /** @param list<int> $known */
    public function current(array $known): ?Payment
    {
        $payments = $this->repository->known($known);

        return array_find($payments, self::confirmed(...)) ?? $payments[0] ?? null;
    }

    /**
     * @template T
     *
     * @param list<int>     $known
     * @param \Closure(): T $act
     *
     * @return T
     */
    public function held(array $known, \Closure $act): mixed
    {
        return $this->em->getConnection()->transactional(function () use ($known, $act): mixed {
            $this->repository->known($known, true);

            return $act();
        });
    }

    /**
     * @param list<int>                           $known
     * @param \Closure(string): (Payment|Refusal) $bill
     */
    public function open(array $known, \Closure $bill, ?string $method = null): string|Refusal
    {
        $methods = $this->payments->methods();
        $payment = $this->current($known);
        $former = $payment?->getMethod() ?? '';
        $method ??= isset($methods[$former]) ? $former : (string) array_key_first($methods);
        if (!isset($methods[$method])) {
            return new Refusal(t('payments.refusal.method'));
        }

        if (null === $payment || $method !== $former || !$payment->isPayable()) {
            $this->cancel($known);
            $payment = $bill($method);
        }

        return $payment instanceof Refusal ? $payment : $this->urls->generate('payment_code', ['number' => $payment->getNumber()]);
    }

    /** @param list<int> $known */
    public function cancel(array $known, ?Payment $besides = null): void
    {
        foreach ($this->repository->known($known) as $payment) {
            if ($payment !== $besides) {
                $this->payments->cancel($payment);
            }
        }
    }

    /**
     * @param list<int>            $known
     * @param \Closure(bool): bool $pay
     */
    public function settle(Payment $payment, array $known, \Closure $pay): bool
    {
        $this->cancel($known, $payment);

        return $pay(!$this->payments->refundable($payment)) || !$this->payments->refund($payment);
    }

    /** @param list<int> $known */
    public function unpaid(array $known, Payment $revoked): bool
    {
        return !array_any($this->repository->known($known), static fn (Payment $payment): bool => $payment !== $revoked && self::confirmed($payment));
    }

    /**
     * @param list<int>            $known
     * @param \Closure(bool): bool $write
     */
    public function withdraw(array $known, \Closure $write): ?Withdrawal
    {
        return $this->em->wrapInTransaction(function () use ($known, $write): ?Withdrawal {
            $paid = array_filter($this->repository->known($known, true), self::confirmed(...));
            $returned = [] !== $paid && array_all($paid, $this->payments->refundable(...));
            if (!$write($returned)) {
                return null;
            }
            $this->cancel($known);
            foreach ($returned ? $paid : [] as $payment) {
                $this->payments->refund($payment);
            }

            return match (true) {
                $returned => Withdrawal::Returned,
                [] !== $paid => Withdrawal::Owed,
                default => Withdrawal::Unpaid,
            };
        });
    }

    /**
     * @param list<int> $ids
     *
     * @return list<int>
     */
    public function rejected(array $ids): array
    {
        $rejected = array_filter($this->repository->known($ids), static fn (Payment $payment): bool => PaymentStatus::Rejected === $payment->getStatus());

        return array_map(static fn (Payment $payment): int => (int) $payment->getId(), array_values($rejected));
    }

    private static function confirmed(Payment $payment): bool
    {
        return PaymentStatus::Confirmed === $payment->getStatus();
    }
}

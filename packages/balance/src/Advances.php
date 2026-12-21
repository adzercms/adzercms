<?php

declare(strict_types=1);

namespace AdzerCMS\Balance;

use AdzerCMS\Balance\Entity\LedgerEntry;
use AdzerCMS\Balance\Repository\LedgerEntryRepository;
use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Payments\Closings;
use AdzerCMS\Payments\Entity\Payment;
use AdzerCMS\Payments\Repository\ClosingRepository;
use AdzerCMS\Payments\Repository\PaymentRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/** @phpstan-import-type Item from Payment */
final readonly class Advances
{
    public const UNNAMED = 'the item of the closing receipt is not named';

    public function __construct(
        private EntityManagerInterface $em,
        private Ledger $ledger,
        private Offsets $offsets,
        private LedgerEntryRepository $entries,
        private PaymentRepository $payments,
        private ClosingRepository $closed,
        private Closings $closings,
        private TranslatorInterface $translator,
    ) {
    }

    /** @param list<Item> $items */
    public function handOver(User $user, LedgerKind $kind, int $subject, array $items, ?string $phone, ?string $email): ?Refusal
    {
        return $this->em->wrapInTransaction(function () use ($user, $kind, $subject, $items, $phone, $email): ?Refusal {
            $this->ledger->lock($user);
            $sums = [];
            foreach ($this->offsets->shares([(int) $user->getId()]) as $share) {
                if ($share->of($kind->key(), $subject)) {
                    $sums[(int) $share->payment] = Money::add($sums[(int) $share->payment] ?? '0', $share->amount);
                }
            }

            $payments = [];
            foreach ($this->payments->findBy(['id' => array_keys($sums)]) as $payment) {
                $payments[(int) $payment->getId()] = $payment;
            }
            $closed = $this->closed->closed(array_values($payments));

            foreach ($sums as $id => $sum) {
                $payment = $payments[$id] ?? null;
                $part = self::cut($items, null === $payment ? $sum : Money::least($sum, self::open($payment, $closed[$id] ?? [])));
                if (null === $payment || [] === $part) {
                    continue;
                }
                $refusal = $this->closings->record($payment, $kind->key(), (string) $subject, $part, $phone, $email);
                if (null !== $refusal) {
                    return $refusal;
                }
            }

            return null;
        });
    }

    /**
     * @param list<LedgerKind> $kinds
     *
     * @return array{closed: list<string>, failures: list<string>}
     */
    public function period(array $kinds, string $series, string $period, \DateTimeImmutable $until, string $item): array
    {
        $open = $this->entries->advances($series, $period, $until);
        if ([] === $open || '' === $item) {
            return ['closed' => [], 'failures' => [] === $open ? [] : [self::UNNAMED]];
        }

        $keys = array_map(static fn (LedgerKind $kind): string => $kind->key(), $kinds);
        $owners = array_map(static fn (LedgerEntry $entry): int => (int) $entry->getUser()->getId(), $open);
        $paid = [];
        foreach ($this->offsets->shares(array_values(array_unique($owners)), $until) as $share) {
            if (null !== $share->payment && \in_array($share->kind, $keys, true)) {
                $paid[$share->payment] = Money::add($paid[$share->payment] ?? '0', $share->amount);
            }
        }
        $closed = $this->closed->closed(array_map(self::payment(...), $open));

        $done = [];
        $failures = [];
        foreach ($open as $entry) {
            $payment = self::payment($entry);
            $user = $entry->getUser();
            $before = $closed[(int) $payment->getId()] ?? [];
            $due = Money::least(Money::sub($paid[(int) $payment->getId()] ?? '0', $before[$series] ?? '0'), self::open($payment, $before));
            if (!Money::isPositive($due)) {
                continue;
            }

            $refusal = $this->closings->record($payment, $series, $period, [['name' => $item, 'quantity' => 1, 'price' => $due]], $user->getPhone(), $user->getEmail());
            if (null === $refusal) {
                $done[] = \sprintf('%s %s', $payment->getNumber(), $due);
            } else {
                $failures[] = \sprintf('%s — %s', $payment->getNumber(), $refusal->reason->trans($this->translator));
            }
        }

        return ['closed' => $done, 'failures' => $failures];
    }

    private static function payment(LedgerEntry $entry): Payment
    {
        return $entry->getPayment() ?? throw new \LogicException(\sprintf('movement %d has no payment', $entry->getId()));
    }

    /** @param array<string, string> $closed */
    private static function open(Payment $payment, array $closed): string
    {
        return array_reduce($closed, Money::sub(...), $payment->getAmount());
    }

    /**
     * @param list<Item> $items
     *
     * @return list<Item>
     */
    private static function cut(array &$items, string $sum): array
    {
        $left = Money::toMinorUnits($sum);
        $part = [];
        while ($left > 0 && null !== $item = array_shift($items)) {
            $price = Money::toMinorUnits($item['price']);
            if ($price <= 0) {
                continue;
            }

            $whole = min($item['quantity'], intdiv($left, $price));
            if ($whole > 0) {
                $part[] = ['quantity' => $whole] + $item;
                $left -= $whole * $price;
                $rest = [['quantity' => $item['quantity'] - $whole] + $item];
            } else {
                $part[] = ['quantity' => 1, 'price' => Money::fromMinorUnits($left)] + $item;
                $rest = [['quantity' => 1, 'price' => Money::fromMinorUnits($price - $left)] + $item, ['quantity' => $item['quantity'] - 1] + $item];
                $left = 0;
            }
            array_unshift($items, ...array_filter($rest, static fn (array $line): bool => $line['quantity'] > 0));
        }

        return $part;
    }
}

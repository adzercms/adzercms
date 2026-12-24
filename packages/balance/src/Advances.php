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
use AdzerCMS\Payments\PaymentService;
use AdzerCMS\Payments\Repository\ClosingRepository;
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
            $shares = $this->offsets->shares([(int) $user->getId()]);
            $sums = [];
            foreach ($shares as $share) {
                if ($share->of($kind->key(), $subject)) {
                    $sums[(int) $share->payment] = Money::add($sums[(int) $share->payment] ?? '0', $share->amount);
                }
            }

            $credits = $this->entries->credits(array_values(array_filter(array_keys($sums))));
            $spent = [];
            $rubles = [];
            foreach ($shares as $share) {
                $credit = $credits[(int) $share->payment] ?? null;
                if (null === $credit) {
                    continue;
                }
                $before = $spent[$share->payment] ?? '0';
                $spent[$share->payment] = Money::add($before, $share->amount);
                if ($share->of($kind->key(), $subject)) {
                    $rubles[$share->payment] = Money::add($rubles[$share->payment] ?? '0', Money::sub(self::rubles($credit, $spent[$share->payment]), self::rubles($credit, $before)));
                }
            }
            $closed = $this->closed->closed(array_values(array_map(self::payment(...), $credits)));

            foreach ($sums as $id => $sum) {
                $taken = PaymentService::cut($items, $sum);
                $credit = $credits[$id] ?? null;
                if (null === $credit) {
                    continue;
                }
                $payment = self::payment($credit);
                $part = self::paid($credit, $taken, Money::least($rubles[$id] ?? '0', self::open($payment, $closed[$id] ?? [])));
                if ([] === $part) {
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
            $due = Money::least(Money::sub(self::rubles($entry, $paid[(int) $payment->getId()] ?? '0'), $before[$series] ?? '0'), self::open($payment, $before));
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

    // ACMS-SHOP-0301
    private static function rubles(LedgerEntry $credit, string $spent): string
    {
        return Money::portion(self::payment($credit)->getAmount(), $spent, $credit->getAmount());
    }

    /**
     * @param list<Item> $items
     *
     * @return list<Item>
     */
    private static function paid(LedgerEntry $credit, array $items, string $rubles): array
    {
        $amount = self::payment($credit)->getAmount();
        $priced = array_map(static fn (array $item): array => [...$item, 'price' => Money::portion($item['price'], $amount, $credit->getAmount(), \RoundingMode::AwayFromZero)], $items);

        return PaymentService::cut($priced, $rubles);
    }

    /** @param array<string, string> $closed */
    private static function open(Payment $payment, array $closed): string
    {
        return array_reduce($closed, Money::sub(...), $payment->getAmount());
    }
}

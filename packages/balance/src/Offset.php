<?php

declare(strict_types=1);

namespace AdzerCMS\Balance;

use AdzerCMS\Core\Ui\Money;

final class Offset
{
    /** @var list<array{payment: ?int, amount: string}> */
    private array $credits = [];

    /** @var list<array{kind: string, subject: ?int, amount: string}> */
    private array $debts = [];

    /** @var list<Share> */
    private array $shares = [];

    public function credit(?int $payment, string $amount): void
    {
        while (Money::isPositive($amount)) {
            $debt = array_shift($this->debts);
            if (null === $debt) {
                $this->credits[] = ['payment' => $payment, 'amount' => $amount];

                return;
            }

            $taken = Money::least($amount, $debt['amount']);
            $this->shares[] = new Share($payment, $debt['kind'], $debt['subject'], $taken);
            $amount = Money::sub($amount, $taken);
            $debt['amount'] = Money::sub($debt['amount'], $taken);
            if (Money::isPositive($debt['amount'])) {
                array_unshift($this->debts, $debt);
            }
        }
    }

    public function spend(string $kind, ?int $subject, string $amount): void
    {
        while (Money::isPositive($amount)) {
            $credit = array_shift($this->credits);
            if (null === $credit) {
                $this->debts[] = ['kind' => $kind, 'subject' => $subject, 'amount' => $amount];

                return;
            }

            $taken = Money::least($amount, $credit['amount']);
            $this->shares[] = new Share($credit['payment'], $kind, $subject, $taken);
            $amount = Money::sub($amount, $taken);
            $credit['amount'] = Money::sub($credit['amount'], $taken);
            if (Money::isPositive($credit['amount'])) {
                array_unshift($this->credits, $credit);
            }
        }
    }

    public function refund(string $kind, int $subject, string $amount): void
    {
        $kept = [];
        $returned = [];
        foreach ($this->shares as $share) {
            $back = $share->of($kind, $subject) ? Money::least($amount, $share->amount) : '0';
            if (!Money::isPositive($back)) {
                $kept[] = $share;

                continue;
            }

            $amount = Money::sub($amount, $back);
            $returned[] = [$share->payment, $back];
            $rest = Money::sub($share->amount, $back);
            if (Money::isPositive($rest)) {
                $kept[] = new Share($share->payment, $kind, $subject, $rest);
            }
        }

        $this->shares = $kept;
        foreach ([...$returned, [null, $amount]] as [$payment, $back]) {
            $this->credit($payment, $back);
        }
    }

    /** @return list<Share> */
    public function shares(): array
    {
        return $this->shares;
    }
}

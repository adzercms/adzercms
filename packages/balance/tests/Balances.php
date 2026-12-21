<?php

declare(strict_types=1);

namespace AdzerCMS\Balance\Tests;

use AdzerCMS\Balance\BalanceAccounts;
use AdzerCMS\Balance\Entity\BalanceAccount;
use AdzerCMS\Balance\EntryKind;
use AdzerCMS\Balance\Ledger;
use AdzerCMS\Balance\TopUps;
use AdzerCMS\BankTransfer\BankTransferService;
use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Payments\Acquiring\PaymentCallback;
use AdzerCMS\Payments\Entity\Payment;
use AdzerCMS\Payments\PaymentService;
use AdzerCMS\Payments\PaymentStatus;

trait Balances
{
    protected function account(User $user): BalanceAccount
    {
        return $this->reread(self::service(BalanceAccounts::class)->of($user));
    }

    protected function acquire(): void
    {
        $this->configure([BankTransferService::CARD => '2200 0000 0000 0000']);
    }

    protected function fund(User $user, string $amount): void
    {
        self::service(Ledger::class)->record($user, EntryKind::Adjustment, $amount, 'Opening balance');
    }

    protected function topUp(User $user, string $amount): Payment
    {
        $payment = self::service(TopUps::class)->order($user, $amount, BankTransferService::METHOD);

        return $payment instanceof Payment ? $payment : self::fail(self::phrase($payment->reason));
    }

    protected static function confirm(Payment $payment, string $operation): void
    {
        self::service(PaymentService::class)->conclude(new PaymentCallback($payment->getNumber(), PaymentStatus::Confirmed, $operation));
    }

    protected static function reason(mixed $outcome): string
    {
        return $outcome instanceof Refusal ? self::phrase($outcome->reason) : self::fail('the action passed where a refusal was expected');
    }
}

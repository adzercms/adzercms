<?php

declare(strict_types=1);

namespace AdzerCMS\Balance\Twig;

use AdzerCMS\Balance\BalanceAccounts;
use AdzerCMS\Balance\Entity\BalanceAccount;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Payments\PaymentService;
use Symfony\Contracts\Translation\TranslatableInterface;
use Twig\Attribute\AsTwigFunction;

final readonly class BalanceFunctions
{
    public function __construct(
        private BalanceAccounts $accounts,
        private PaymentService $payments,
    ) {
    }

    #[AsTwigFunction('account_number')]
    public function number(User $user): string
    {
        return $this->accounts->number($user);
    }

    #[AsTwigFunction('balance_account')]
    public function account(User $user): BalanceAccount
    {
        return $this->accounts->of($user);
    }

    #[AsTwigFunction('payment_method')]
    public function method(string $method): TranslatableInterface|string
    {
        return $this->payments->methods()[$method] ?? $method;
    }
}

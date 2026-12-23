<?php

declare(strict_types=1);

namespace AdzerCMS\Payments\Acquiring;

use AdzerCMS\Contracts\Setting\Owner;
use AdzerCMS\Payments\Entity\Closing;
use AdzerCMS\Payments\Entity\Payment;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatableInterface;

#[AutoconfigureTag]
interface AcquiringService extends Owner
{
    public function ready(): bool;

    public function floor(): string;

    /** @return list<string> */
    public function origins(): array;

    /** @return array<string, TranslatableInterface> */
    public function methods(): array;

    /** @return array<string, string> */
    public function fees(): array;

    public function saves(): bool;

    public function binds(): bool;

    public function manual(): bool;

    public function lifetime(): \DateInterval;

    /** @throws PaymentFailed */
    public function start(Payment $payment, Addresses $addresses): PaymentOffer;

    /** @throws PaymentFailed */
    public function bind(Payment $binding, Addresses $addresses): PaymentOffer;

    /** @throws PaymentFailed */
    public function state(Payment $payment): ?PaymentCallback;

    /** @throws PaymentFailed */
    public function callback(Request $request): ?PaymentCallback;

    public function acknowledgement(): Response;

    /** @throws PaymentFailed */
    public function charge(Payment $payment, string $token, Addresses $addresses): PaymentCallback;

    /** @throws PaymentFailed */
    public function forget(string $payer, string $token): void;

    /** @throws PaymentFailed */
    public function close(Closing $closing): void;

    /** @throws PaymentFailed */
    public function refund(Payment $payment): bool;
}

<?php

declare(strict_types=1);

namespace AdzerCMS\Payments;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Account\ContactKind;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Payments\Acquiring\AcquiringService;
use AdzerCMS\Payments\Acquiring\Addresses;
use AdzerCMS\Payments\Acquiring\PaymentCallback;
use AdzerCMS\Payments\Acquiring\PaymentFailed;
use AdzerCMS\Payments\Acquiring\PaymentOffer;
use AdzerCMS\Payments\Controller\PaymentController;
use AdzerCMS\Payments\Entity\Closing;
use AdzerCMS\Payments\Entity\Payment;
use AdzerCMS\Payments\Repository\PaymentRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Clock\now;
use function Symfony\Component\Translation\t;

/** @phpstan-import-type Item from Payment */
final class PaymentService
{
    private readonly ?AcquiringService $acquiring;

    /** @param iterable<AcquiringService> $modules */
    public function __construct(
        #[AutowireIterator(AcquiringService::class)]
        iterable $modules,
        private readonly PaymentRepository $payments,
        private readonly EventDispatcherInterface $events,
        private readonly UrlGeneratorInterface $urls,
        private readonly EntityManagerInterface $em,
    ) {
        $this->acquiring = [...$modules][0] ?? null;
    }

    public function ready(): bool
    {
        return true === $this->acquiring?->ready();
    }

    /** @return array<string, TranslatableInterface> */
    public function methods(): array
    {
        return $this->ready() ? $this->module()->methods() : [];
    }

    public function floor(): string
    {
        return $this->ready() ? Money::normalize($this->module()->floor()) : Money::normalize('0');
    }

    /** @return array<string, string> */
    public function fees(): array
    {
        return $this->ready() ? array_filter(array_map(trim(...), $this->module()->fees()), static fn (string $fee): bool => '' !== $fee) : [];
    }

    /** @return list<string> */
    public function origins(): array
    {
        return $this->ready() ? $this->module()->origins() : [];
    }

    public function saves(): bool
    {
        return $this->ready() && $this->module()->saves();
    }

    public function binds(): bool
    {
        return $this->saves() && $this->module()->binds();
    }

    /** @param list<Item> $items */
    public function order(array $items, string $method, string $description, ?string $phone, ?string $email, string $back, ?string $payer = null, bool $remember = false): Payment|Refusal
    {
        if (!isset($this->methods()[$method])) {
            return new Refusal(t('payments.refusal.method'));
        }

        $refusal = $this->contacts($phone, $email) ?? $this->above($amount = self::sum($items));
        if (null !== $refusal) {
            return $refusal;
        }

        $payment = new Payment($items, $amount, $method, $description, ContactKind::Phone->normalize($phone), ContactKind::Email->normalize($email), $payer, $back, $this->module()->lifetime());
        if ($remember && $this->saves()) {
            $payment->remember();
        }
        $this->em->persist($payment);
        $this->em->flush();

        return $payment;
    }

    public function start(Payment $payment): PaymentOffer|Refusal
    {
        $offer = $payment->offer();
        if (null !== $offer) {
            return $offer;
        }

        try {
            $offer = $this->module()->start($payment, $this->addresses($payment));
        } catch (PaymentFailed $failure) {
            $this->em->flush();

            return self::failed($failure);
        }
        $payment->keep($offer);
        $this->em->flush();

        return $offer;
    }

    public function bind(string $payer, ?string $phone, ?string $email, string $back): PaymentOffer|Refusal
    {
        if (!$this->binds()) {
            return new Refusal(t('payments.refusal.binding'));
        }

        $binding = new Payment([], Money::normalize('0'), Payment::BINDING, '', ContactKind::Phone->normalize($phone), ContactKind::Email->normalize($email), $payer, $back, $this->module()->lifetime());
        $binding->remember();
        $this->em->persist($binding);
        $this->em->flush();

        try {
            $offer = $this->module()->bind($binding, $this->addresses($binding));
        } catch (PaymentFailed $failure) {
            return self::failed($failure);
        }
        $binding->keep($offer);
        $this->em->flush();

        return $offer;
    }

    /** @param list<Item> $items */
    public function charge(array $items, string $description, ?string $phone, ?string $email, string $payer, string $token): Payment|Refusal
    {
        if (!$this->saves()) {
            return new Refusal(t('payments.refusal.saving'));
        }

        $refusal = $this->contacts($phone, $email) ?? $this->above($amount = self::sum($items));
        if (null !== $refusal) {
            return $refusal;
        }

        $payment = new Payment($items, $amount, Payment::SAVED, $description, ContactKind::Phone->normalize($phone), ContactKind::Email->normalize($email), $payer, '', $this->module()->lifetime());
        $this->em->persist($payment);
        $this->em->flush();

        try {
            $outcome = $this->module()->charge($payment, $token, $this->addresses($payment));
        } catch (PaymentFailed) {
            $outcome = null;
        }

        if (PaymentStatus::Confirmed !== $outcome?->status) {
            $payment->setStatus(PaymentStatus::Rejected);
            $this->em->flush();

            return $payment;
        }

        $this->em->flush();
        $this->settle($payment, $outcome);

        return $payment;
    }

    public function forget(string $payer, string $token): ?Refusal
    {
        try {
            $this->module()->forget($payer, $token);
        } catch (PaymentFailed $failure) {
            return self::failed($failure);
        }

        return null;
    }

    public function unclosable(Closing $closing): ?Refusal
    {
        return $closing->getPayment()->isAdvance()
            ? $this->contacts($closing->getPhone(), $closing->getEmail())
            : new Refusal(t('payments.refusal.closing'));
    }

    public function close(Closing $closing): ?Refusal
    {
        $refusal = $this->unclosable($closing);
        if (null !== $refusal) {
            return $refusal;
        }

        try {
            $this->module()->close($closing);
        } catch (PaymentFailed $failure) {
            return self::failed($failure);
        }

        return null;
    }

    /** @throws PaymentFailed */
    public function refresh(Payment $payment): void
    {
        if (PaymentStatus::Pending !== $payment->getStatus() || !$this->ready()) {
            return;
        }

        $state = $this->module()->state($payment);

        if (PaymentStatus::Confirmed === $state?->status) {
            $this->settle($payment, $state);

            return;
        }

        if (null !== $state && PaymentStatus::Pending !== $state->status) {
            $payment->setStatus($state->status);
            $this->em->flush();
        }
    }

    /** @throws PaymentFailed */
    public function callback(Request $request): bool
    {
        $callback = $this->module()->callback($request);
        if (null === $callback) {
            return false;
        }

        $this->conclude($callback);

        return true;
    }

    public function conclude(PaymentCallback $outcome): void
    {
        $payment = '' !== $outcome->number
            ? $this->payments->findByNumber($outcome->number)
            : (null !== $outcome->operationId ? $this->payments->findByOperation($outcome->operationId) : null);

        if (null === $payment) {
            return;
        }

        if (PaymentStatus::Rejected === $outcome->status && PaymentStatus::Pending === $payment->getStatus()) {
            $payment->setStatus(PaymentStatus::Rejected)->setOperationId($outcome->operationId ?? $payment->getOperationId());
            $this->em->flush();

            return;
        }

        if (PaymentStatus::Confirmed === $outcome->status) {
            $this->settle($payment, $outcome);
        }
    }

    public function revocable(string $method): bool
    {
        return $this->ready() && $this->module()->manual() && isset($this->module()->methods()[$method]);
    }

    public function revoke(Payment $payment): bool
    {
        if (!$this->revocable($payment->getMethod())) {
            return false;
        }

        $revoked = $this->em->wrapInTransaction(function () use ($payment): ?Payment {
            $locked = $this->em->find(Payment::class, $payment->getId(), LockMode::PESSIMISTIC_WRITE);
            if (null === $locked || PaymentStatus::Confirmed !== $locked->getStatus()) {
                return null;
            }

            $locked->revoke();
            $this->events->dispatch(new PaymentRevoking($locked));
            $this->em->flush();

            return $locked;
        });

        if (null === $revoked) {
            return false;
        }

        $this->events->dispatch(new PaymentRevoked($revoked));

        return true;
    }

    public function acknowledgement(): \Symfony\Component\HttpFoundation\Response
    {
        return $this->module()->acknowledgement();
    }

    /** @return list<Payment> */
    public function awaiting(string $payer): array
    {
        return $this->ready() && $this->module()->manual() ? $this->payments->awaiting($payer, array_keys($this->module()->methods()), now()) : [];
    }

    public function cancel(Payment $payment): void
    {
        $this->em->wrapInTransaction(function () use ($payment): void {
            $locked = $this->em->find(Payment::class, $payment->getId(), LockMode::PESSIMISTIC_WRITE);
            if (PaymentStatus::Pending === $locked?->getStatus()) {
                $locked->setStatus(PaymentStatus::Cancelled);
            }
        });
    }

    public function refundable(Payment $payment): bool
    {
        return $this->ready() && !$this->module()->manual() && isset($this->module()->methods()[$payment->getMethod()]);
    }

    public function refund(Payment $payment): bool
    {
        return $this->refundable($payment) && $this->em->wrapInTransaction(function () use ($payment): bool {
            $locked = $this->em->find(Payment::class, $payment->getId(), LockMode::PESSIMISTIC_WRITE);
            if (PaymentStatus::Confirmed !== $locked?->getStatus()) {
                return false;
            }
            $locked->setStatus(PaymentStatus::Refunding);

            return true;
        });
    }

    /** @return array{refunded: list<string>, failures: list<string>} */
    public function refundAsked(): array
    {
        $refunded = [];
        $failures = [];
        foreach ($this->payments->findBy(['status' => PaymentStatus::Refunding], ['id' => 'ASC']) as $payment) {
            $outcome = $this->em->wrapInTransaction(function () use ($payment): bool|PaymentFailed {
                $locked = $this->em->find(Payment::class, $payment->getId(), LockMode::PESSIMISTIC_WRITE);
                if (PaymentStatus::Refunding !== $locked?->getStatus()) {
                    return false;
                }

                try {
                    $returned = $this->module()->refund($locked);
                } catch (PaymentFailed $failure) {
                    return $failure;
                }
                if ($returned) {
                    $locked->setStatus(PaymentStatus::Refunded);
                }

                return $returned;
            });

            if ($outcome instanceof PaymentFailed) {
                $failures[] = \sprintf('%s — %s', $payment->getNumber(), $outcome->getMessage());
            } elseif ($outcome) {
                $refunded[] = \sprintf('%s %s', $payment->getNumber(), $payment->getAmount());
            }
        }

        return ['refunded' => $refunded, 'failures' => $failures];
    }

    public function cancelStale(): int
    {
        return $this->em->wrapInTransaction(function (): int {
            $stale = $this->payments->lockStale(now());
            foreach ($stale as $payment) {
                $payment->setStatus(PaymentStatus::Cancelled);
            }
            $this->em->flush();

            return \count($stale);
        });
    }

    /** @return array{settled: list<string>, failures: list<string>} */
    public function settleStarted(): array
    {
        $settled = [];
        $failures = [];

        foreach ($this->payments->started(now()) as $payment) {
            try {
                $this->refresh($payment);
            } catch (PaymentFailed $failure) {
                $failures[] = $failure->getMessage();

                continue;
            }

            if (PaymentStatus::Confirmed === $payment->getStatus()) {
                $settled[] = $payment->getNumber();
            }
        }

        return ['settled' => $settled, 'failures' => array_values(array_unique($failures))];
    }

    private function settle(Payment $payment, PaymentCallback $callback): void
    {
        $confirmed = $this->em->wrapInTransaction(function () use ($payment, $callback): ?Payment {
            $locked = $this->em->find(Payment::class, $payment->getId(), LockMode::PESSIMISTIC_WRITE);
            if (null === $locked || null !== $locked->getConfirmedAt()) {
                return null;
            }

            $taken = null !== $callback->operationId ? $this->payments->findByOperation($callback->operationId) : null;
            if (null !== $taken && $taken->getId() !== $locked->getId()) {
                return null;
            }

            $locked->confirm(
                null !== $callback->amount ? Money::normalize($callback->amount) : $locked->getAmount(),
                $callback->operationId,
                null !== $callback->fee ? Money::normalize($callback->fee) : null,
            );
            $this->em->flush();
            $this->events->dispatch(new PaymentConfirming($locked, $locked->remembers() ? $callback->card : null, $callback->cardPrint));
            $this->em->flush();

            return $locked;
        });

        if (null !== $confirmed) {
            $this->events->dispatch(new PaymentConfirmed($confirmed));
        }
    }

    private function addresses(Payment $payment): Addresses
    {
        return new Addresses(
            $this->urls->generate(PaymentController::CALLBACK, [], UrlGeneratorInterface::ABSOLUTE_URL),
            $this->urls->generate('payment_return', ['number' => $payment->getNumber()], UrlGeneratorInterface::ABSOLUTE_URL),
        );
    }

    private function contacts(?string $phone, ?string $email): ?Refusal
    {
        return null === ContactKind::Phone->normalize($phone) && null === ContactKind::Email->normalize($email)
            ? new Refusal(t('payments.refusal.contact'))
            : null;
    }

    private function above(string $amount): ?Refusal
    {
        return Money::compare($amount, $this->floor()) < 0
            ? new Refusal(t('payments.refusal.floor', ['floor' => Money::rubles($this->floor())]))
            : null;
    }

    /** @param list<Item> $items */
    public static function sum(array $items): string
    {
        $amount = Money::normalize('0');
        foreach ($items as $item) {
            $amount = Money::add($amount, Money::multiply($item['price'], $item['quantity']));
        }

        return $amount;
    }

    // ACMS-SHOP-0301
    public static function share(Payment $payment, string $sum): string
    {
        return Money::portion($sum, $payment->getAmount(), self::sum($payment->getItems()));
    }

    /**
     * @param list<Item> $items
     *
     * @return list<Item>
     */
    public static function cut(array &$items, string $sum): array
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

    private static function failed(PaymentFailed $failure): Refusal
    {
        return new Refusal(t('payments.refusal.provider', ['reason' => $failure->getMessage()]));
    }

    private function module(): AcquiringService
    {
        return $this->acquiring ?? throw new PaymentFailed('no acquiring module is selected');
    }
}

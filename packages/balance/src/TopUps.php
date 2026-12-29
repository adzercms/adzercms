<?php

declare(strict_types=1);

namespace AdzerCMS\Balance;

use AdzerCMS\Balance\Controller\Cabinet\BalanceController;
use AdzerCMS\Balance\Entity\LedgerEntry;
use AdzerCMS\Balance\Repository\LedgerEntryRepository;
use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Contracts\Ui\CabinetEntry;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Notice\Notifier;
use AdzerCMS\Core\Setting\Language;
use AdzerCMS\Core\Ui\Entries;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Payments\Entity\Payment;
use AdzerCMS\Payments\PaymentConfirmed;
use AdzerCMS\Payments\PaymentConfirming;
use AdzerCMS\Payments\PaymentRevoked;
use AdzerCMS\Payments\PaymentRevoking;
use AdzerCMS\Payments\PaymentService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

use function Symfony\Component\Translation\t;

final readonly class TopUps
{
    private const STEP = 100;

    /** @param iterable<SuggestedTopUp> $suggestions */
    public function __construct(
        private PaymentService $payments,
        private LedgerEntryRepository $entries,
        private Ledger $ledger,
        private BalanceAccounts $accounts,
        private BalanceSettings $settings,
        private Currencies $currencies,
        private TopUpSums $sums,
        private EntityManagerInterface $em,
        private Language $language,
        private Notifier $notifier,
        private UrlGeneratorInterface $urls,
        private Entries $ui,
        private TranslatorInterface $translator,
        #[AutowireIterator(SuggestedTopUp::class)]
        private iterable $suggestions,
    ) {
    }

    public function minimum(): string
    {
        return Money::greatest($this->currencies->into($this->payments->floor()) ?? '0', $this->settings->minimum());
    }

    /** @return list<string> */
    public function presets(): array
    {
        $minimum = $this->minimum();

        return array_values(array_filter(
            $this->settings->presets(),
            static fn (string $preset): bool => Money::isPositive($preset) && Money::compare($preset, $minimum) >= 0,
        ));
    }

    public function suggested(User $user, ?string $short = null): string
    {
        $currency = $this->currencies->current();
        $minimum = $this->minimum();
        $amount = Money::normalize('0');
        foreach ($this->suggestions as $suggestion) {
            $amount = Money::greatest($amount, $suggestion->amount($user, $currency));
        }
        if (Money::isZero($amount)) {
            $presets = $this->presets();
            $amount = [] === $presets ? $minimum : array_reduce($presets, Money::least(...), $presets[0]);
        }

        $debt = Money::sub('0', $this->accounts->of($user)->getBalance($currency));
        if (Money::isPositive($debt)) {
            $amount = Money::add($amount, $debt);
        }

        foreach ([$short, $this->settings->usual(), $minimum] as $floor) {
            $amount = null === $floor ? $amount : Money::greatest($amount, $floor);
        }

        return Money::CURRENCY === $currency ? Money::upTo($amount, self::STEP) : Money::wholeUp($amount);
    }

    public function charge(string $amount): ?string
    {
        return $this->currencies->rubles($this->whole(Money::parse($amount) ?? '0'));
    }

    public function closed(): ?Refusal
    {
        return null === $this->charge('0') ? new Refusal(t('balance.refusal.rate')) : null;
    }

    public function contactless(User $user): ?Refusal
    {
        return null === $user->getPhone() && null === $user->getEmail()
            ? $this->ui->refusal(t('balance.refusal.contactless'), CabinetEntry::Contacts)
            : null;
    }

    public function whole(string $amount): string
    {
        return Money::wholeUp(Money::greatest($amount, $this->minimum()));
    }

    public function item(User $user): string
    {
        return $this->language->within(null, fn (): string => $this->translator->trans('balance.top_up.item', ['number' => $this->accounts->number($user)]));
    }

    public function order(User $user, string $amount, string $method, bool $remember = false, ?string $back = null): Payment|Refusal
    {
        $refusal = $this->contactless($user) ?? $this->closed();
        if (null !== $refusal) {
            return $refusal;
        }

        return $this->em->wrapInTransaction(function () use ($user, $amount, $method, $remember, $back): Payment|Refusal {
            $sum = $this->whole(Money::parse($amount) ?? '0');
            $back ??= $this->urls->generate(BalanceController::PAGE, [], UrlGeneratorInterface::ABSOLUTE_URL);
            $awaiting = $this->awaiting($user);
            $same = array_find($awaiting, fn (Payment $payment): bool => $method === $payment->getMethod() && $this->of($payment, $sum));
            $payment = $same?->returnTo($back) ?? $this->fresh($user, $sum, $method, $remember, $back);
            if ($payment instanceof Refusal) {
                return $payment;
            }

            foreach ($awaiting as $former) {
                if ($former !== $payment) {
                    $this->payments->cancel($former);
                }
            }

            return $payment;
        });
    }

    /** @return list<Payment> */
    public function awaiting(User $user): array
    {
        return $this->payments->awaiting($this->accounts->number($user));
    }

    public function cancel(User $user, string $number): ?Refusal
    {
        $payment = array_find($this->awaiting($user), static fn (Payment $payment): bool => $number === $payment->getNumber());
        if (null === $payment) {
            return new Refusal(t('balance.refusal.not_awaiting'));
        }

        $this->payments->cancel($payment);

        return null;
    }

    private function of(Payment $payment, string $sum): bool
    {
        ['amount' => $amount, 'currency' => $currency] = $this->sums->credited($payment);

        return $currency === $this->currencies->current() && 0 === Money::compare($amount, $sum);
    }

    private function fresh(User $user, string $sum, string $method, bool $remember, string $back): Payment|Refusal
    {
        $item = $this->item($user);
        $payment = $this->payments->order(
            [['name' => $item, 'quantity' => 1, 'price' => (string) $this->currencies->rubles($sum)]],
            $method,
            $item,
            $user->getPhone(),
            $user->getEmail(),
            $back,
            $this->accounts->number($user),
            $remember,
        );
        if ($payment instanceof Payment && !$this->currencies->native()) {
            $this->sums->keep($payment, $sum, $this->currencies->current());
        }

        return $payment;
    }

    public function revoke(LedgerEntry $entry): ?Refusal
    {
        $payment = $entry->getPayment();

        return null !== $payment && $this->payments->revoke($payment) ? null : new Refusal(t('balance.refusal.unrevocable'));
    }

    #[AsEventListener]
    public function confirming(PaymentConfirming $event): void
    {
        $user = $this->payer($event->payment);
        if (null !== $user) {
            ['amount' => $amount, 'currency' => $currency] = $this->sums->credited($event->payment);
            $this->ledger->credit($user, $amount, '', $event->payment, $currency);
        }
    }

    #[AsEventListener]
    public function confirmed(PaymentConfirmed $event): void
    {
        $this->announce($event->payment, BalanceEvent::PaymentReceived);
    }

    #[AsEventListener]
    public function revoking(PaymentRevoking $event): void
    {
        $entry = $this->entries->findOneBy(['payment' => $event->payment]);
        if (null !== $entry) {
            $this->ledger->revoke($entry);
        }
    }

    #[AsEventListener]
    public function revoked(PaymentRevoked $event): void
    {
        $this->announce($event->payment, BalanceEvent::PaymentRevoked);
    }

    private function announce(Payment $payment, BalanceEvent $event): void
    {
        $user = $this->payer($payment);
        if (null !== $user) {
            $this->notifier->notify($user, $event, $this->sums->credited($payment));
        }
    }

    private function payer(Payment $payment): ?User
    {
        $payer = $payment->getPayer();

        return null === $payer || $payment->isBinding() ? null : $this->accounts->findByNumber($payer);
    }
}

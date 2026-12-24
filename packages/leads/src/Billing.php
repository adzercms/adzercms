<?php

declare(strict_types=1);

namespace AdzerCMS\Leads;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Notice\Notifier;
use AdzerCMS\Core\Repository\UserRepository;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Core\Ui\Stored;
use AdzerCMS\Core\Ui\Toast;
use AdzerCMS\Leads\Controller\PaymentController;
use AdzerCMS\Leads\Entity\Lead;
use AdzerCMS\Leads\Entity\LeadPayment;
use AdzerCMS\Payments\Closings;
use AdzerCMS\Payments\Entity\Payment;
use AdzerCMS\Payments\OwnerPayments;
use AdzerCMS\Payments\PaymentConfirmed;
use AdzerCMS\Payments\PaymentConfirming;
use AdzerCMS\Payments\PaymentRevoking;
use AdzerCMS\Payments\PaymentService;
use AdzerCMS\Payments\Withdrawal;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

use function Symfony\Component\Translation\t;

final readonly class Billing
{
    public const SERIES = 'lead';

    public function __construct(
        private EntityManagerInterface $em,
        private UrlGeneratorInterface $urls,
        private TranslatorInterface $translator,
        private Toast $toast,
        private Notifier $notifier,
        private UserRepository $users,
        private Feed $feed,
        private ?PaymentService $acquiring = null,
        private ?OwnerPayments $payments = null,
        private ?Closings $closings = null,
    ) {
    }

    /** @return array<string, TranslatableInterface> */
    public function methods(): array
    {
        return $this->acquiring?->methods() ?? [];
    }

    /** @return array{address: ?string, payment: ?Payment, issuable: bool, stored: Stored}|null */
    public function card(Lead $lead): ?array
    {
        $issuable = $this->issuable($lead);

        return $issuable || null !== $lead->getBill() ? [
            'address' => Bill::Awaiting === $lead->getBill() ? $this->address($lead) : null,
            'payment' => $this->payments?->current($lead->getPaymentIds()),
            'issuable' => $issuable,
            'stored' => self::stored($lead),
        ] : null;
    }

    public static function stored(Lead $lead): Stored
    {
        return new Stored('lead_bill/'.$lead->getId(), [$lead->getAmount(), $lead->getBill()?->value]);
    }

    public function issue(Lead $lead, User $author): ?Refusal
    {
        $floor = $this->acquiring?->floor() ?? '0';
        if (!$this->issuable($lead)) {
            return new Refusal(t('leads.refusal.bill'));
        }
        if (Money::compare((string) $lead->getAmount(), $floor) < 0) {
            return new Refusal(t('leads.refusal.floor', ['floor' => Money::precise($floor)]));
        }
        $this->feed->record($lead, $author, $lead->issue(...));

        return null;
    }

    public function open(Lead $lead, string $method): string|Refusal
    {
        return $this->held($lead, function () use ($lead, $method): string|Refusal {
            $this->em->refresh($lead, LockMode::PESSIMISTIC_WRITE);
            if (null === $this->payments || Bill::Awaiting !== $lead->getBill()) {
                return new Refusal(t('leads.refusal.unawaited'));
            }

            return $this->payments->open($lead->getPaymentIds(), fn (string $method): Payment|Refusal => $this->bill($lead, $method), $method);
        });
    }

    /**
     * @template T
     *
     * @param \Closure(): T $act
     *
     * @return T
     */
    public function held(Lead $lead, \Closure $act): mixed
    {
        return null === $this->payments ? $act() : $this->payments->held($lead->getPaymentIds(), $act);
    }

    public function follow(Lead $lead, ?string $amount, StageGroup $group): void
    {
        if (null === $this->payments || null === $lead->getBill()) {
            return;
        }

        $now = $lead->getStage()->getGroup();
        if (StageGroup::Done === $group && StageGroup::Done !== $now) {
            $this->closings?->reopen(self::SERIES, (string) $lead->getId(), false);
        }
        if (null === $lead->getAmount() || !$now->payable()) {
            $this->withdraw($lead, $this->payments);
        } elseif ($lead->getAmount() !== $amount) {
            $this->payments->cancel($lead->getPaymentIds());
        }
        if (StageGroup::Done !== $group) {
            $this->handOver($lead);
        }
    }

    #[AsEventListener]
    public function settle(PaymentConfirming $confirming): void
    {
        $payment = $confirming->payment;
        $lead = $this->billed($payment);
        if (null === $lead || null === $this->payments) {
            return;
        }

        $payments = $this->payments;
        $this->em->refresh($lead, LockMode::PESSIMISTIC_WRITE);
        $this->feed->record($lead, null, static function () use ($lead, $payment, $payments): void {
            if (!$payments->settle($payment, $lead->getPaymentIds(), $lead->settle(...))) {
                $lead->refund();
            }
        });
        $this->handOver($lead);
    }

    #[AsEventListener]
    public function announce(PaymentConfirmed $confirmed): void
    {
        $payment = $confirmed->payment;
        $lead = $this->billed($payment);
        if (Bill::Paid === $lead?->getBill() && $payment === $this->payments?->current($lead->getPaymentIds())) {
            $this->notifier->each($this->users->admins(), LeadsEvent::LeadPaid, ['lead' => $lead, 'amount' => $payment->getAmount()], (string) $payment->getId());
        }
    }

    #[AsEventListener]
    public function unsettle(PaymentRevoking $revoking): void
    {
        $lead = $this->billed($revoking->payment);
        if (null === $lead || true !== $this->payments?->unpaid($lead->getPaymentIds(), $revoking->payment)) {
            return;
        }

        $this->em->refresh($lead, LockMode::PESSIMISTIC_WRITE);
        $this->closings?->reopen(self::SERIES, (string) $lead->getId(), false);
        $this->feed->record($lead, null, $lead->unsettle(...));
    }

    private function issuable(Lead $lead): bool
    {
        return true === $this->acquiring?->ready()
            && null !== $lead->getAmount()
            && !\in_array($lead->getBill(), [Bill::Awaiting, Bill::Paid], true)
            && $lead->getStage()->getGroup()->payable();
    }

    private function withdraw(Lead $lead, OwnerPayments $payments): void
    {
        $sum = ['sum' => Money::precise($payments->current($lead->getPaymentIds())?->getAmount() ?? '0')];
        $outcome = $payments->withdraw($lead->getPaymentIds(), static function (bool $returned) use ($lead): bool {
            $lead->withdraw($returned);

            return true;
        });
        if (Withdrawal::Returned === $outcome) {
            $this->toast->show('success', t('leads.flash.refunding', $sum));
        } elseif (Withdrawal::Owed === $outcome) {
            $this->toast->show('warning', t('leads.flash.return_money', $sum));
        }
    }

    private function handOver(Lead $lead): void
    {
        $payment = Bill::Paid === $lead->getBill() && StageGroup::Done === $lead->getStage()->getGroup()
            ? $this->payments?->current($lead->getPaymentIds())
            : null;
        if (true === $payment?->isAdvance()) {
            $this->closings?->record($payment, self::SERIES, (string) $lead->getId(), $payment->getItems(), $lead->getPhone(), $lead->getEmail());
        }
    }

    private function bill(Lead $lead, string $method): Payment|Refusal
    {
        if (null === $this->acquiring) {
            return new Refusal(t('leads.refusal.unawaited'));
        }

        $title = $this->translator->trans('leads.lead.title', ['number' => $lead->getId()]);
        $payment = $this->acquiring->order(
            [['name' => $lead->getTopic() ?? $title, 'quantity' => 1, 'price' => (string) $lead->getAmount()] + (StageGroup::Done === $lead->getStage()->getGroup() ? ['settled' => true] : [])],
            $method,
            $title,
            $lead->getPhone(),
            $lead->getEmail(),
            $this->address($lead),
        );
        if ($payment instanceof Payment) {
            $lead->pay((int) $payment->getId());
            $this->em->flush();
        }

        return $payment;
    }

    private function address(Lead $lead): string
    {
        return $this->urls->generate(PaymentController::PAGE, ['key' => $lead->getPayKey()], UrlGeneratorInterface::ABSOLUTE_URL);
    }

    private function billed(Payment $payment): ?Lead
    {
        return $this->em->find(LeadPayment::class, $payment->getId())?->getLead();
    }
}

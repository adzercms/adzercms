<?php

declare(strict_types=1);

namespace AdzerCMS\Invoices;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Notice\Notifier;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Invoices\Entity\Invoice;
use AdzerCMS\Invoices\Repository\InvoiceRepository;
use AdzerCMS\Organizations\Entity\Organization;
use AdzerCMS\Organizations\Repository\OrganizationRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Contracts\Service\ResetInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

use function Symfony\Component\Clock\now;
use function Symfony\Component\Translation\t;

final class Invoices implements ResetInterface
{
    public const ACT_PREFIX = 'А';
    public const NUMBER = '\d{4}-\d{'.self::DIGITS.'}';

    private const DIGITS = 5;

    /** @var list<Organization>|null */
    private ?array $sellers = null;

    private readonly ?InvoiceKeeper $keeper;

    /** @param iterable<InvoiceKeeper> $keepers */
    public function __construct(
        private readonly InvoiceRepository $invoices,
        private readonly OrganizationRepository $organizations,
        private readonly InvoiceSettings $settings,
        private readonly Documents $documents,
        private readonly Notifier $notifier,
        private readonly TranslatorInterface $translator,
        private readonly EntityManagerInterface $em,
        #[AutowireIterator(InvoiceKeeper::class)]
        iterable $keepers,
    ) {
        $this->keeper = [...$keepers][0] ?? null;
    }

    public function reset(): void
    {
        $this->sellers = null;
    }

    public function ready(): bool
    {
        return [] !== $this->sellers();
    }

    /** @return list<Organization> */
    public function sellers(): array
    {
        return $this->sellers ??= $this->organizations->ofOperator(true);
    }

    /** @return list<Organization> */
    public function payers(User $user): array
    {
        return $this->organizations->ofUser($user, true);
    }

    public function issue(
        User $user,
        Organization $payer,
        Organization $seller,
        string $amount,
        ?\DateTimeImmutable $day = null,
    ): Invoice {
        $invoice = $this->create($user, $payer, $seller, $amount, $day ?? now());
        $this->announce($invoice, InvoiceEvent::Issued);

        return $invoice;
    }

    /** @phpstan-impure */
    public function remind(User $user, \DateTimeImmutable $day, \DateTimeImmutable $until): ?Invoice
    {
        $sellers = $this->sellers();
        $payers = $this->payers($user);
        $payers = $this->keeper?->reminded($payers) ?? $payers;

        if ([] === $sellers || [] === $payers) {
            return null;
        }

        $invoice = $this->invoices->pending($user);

        if (null === $invoice) {
            $amount = $this->suggested($user);

            if (!Money::isPositive($amount)) {
                return null;
            }

            $invoice = $this->create($user, $payers[0], $sellers[0], $amount, $day);
        }

        $this->announce($invoice, InvoiceEvent::Issued, $until, $day);

        return $invoice;
    }

    private function create(User $user, Organization $payer, Organization $seller, string $amount, \DateTimeImmutable $day): Invoice
    {
        $date = $day->setTime(0, 0);

        return $this->em->wrapInTransaction(function () use ($user, $payer, $seller, $amount, $date): Invoice {
            $invoice = new Invoice(
                $this->nextNumber('number', $date),
                $user,
                $payer,
                $seller,
                Money::normalize($amount),
                $this->settings->vatPercent(),
                $this->purpose($user, $payer),
                $date,
                $date->modify(sprintf('+%d days', $this->settings->dueDays())),
            );

            $this->em->persist($invoice);
            $this->em->flush();

            return $invoice;
        });
    }

    public function pay(Invoice $invoice, ?\DateTimeImmutable $day = null): ?Refusal
    {
        $date = ($day ?? now())->setTime(0, 0);

        $paid = $this->em->wrapInTransaction(function () use ($invoice, $date): ?Invoice {
            $locked = $this->em->find(Invoice::class, $invoice->getId(), LockMode::PESSIMISTIC_WRITE);

            if (null === $locked || $locked->isPaid()) {
                return null;
            }

            $locked->pay($this->nextNumber('actNumber', $date), $date);
            $this->keeper?->credit($locked);
            $this->em->flush();

            return $locked;
        });

        if (null === $paid) {
            return new Refusal(t('invoices.refusal.paid'));
        }

        $this->keeper?->credited($paid);
        $this->announce($paid, InvoiceEvent::Paid);

        return null;
    }

    public function cancel(Invoice $invoice): ?Refusal
    {
        $cancelled = $this->em->wrapInTransaction(function () use ($invoice): bool {
            $locked = $this->em->find(Invoice::class, $invoice->getId(), LockMode::PESSIMISTIC_WRITE);

            if (true !== $locked?->isPending()) {
                return false;
            }

            $locked->cancel();

            return true;
        });

        return $cancelled ? null : new Refusal(t('invoices.refusal.settled'));
    }

    /** @return list<string> */
    public function cancelOverdue(\DateTimeImmutable $day): array
    {
        return $this->em->wrapInTransaction(fn (): array => array_map(
            static fn (Invoice $invoice): string => $invoice->cancel()->getNumber(),
            $this->invoices->lockOverdue($day),
        ));
    }

    public function suggested(User $user): string
    {
        return $this->invoices->lastPaidAmount($user) ?? $this->keeper?->suggested($user) ?? Money::normalize('0');
    }

    private function announce(
        Invoice $invoice,
        InvoiceEvent $event,
        ?\DateTimeImmutable $until = null,
        ?\DateTimeImmutable $day = null,
    ): void {
        $this->notifier->notifyMail(
            $invoice->getUser(),
            $event,
            ['invoice' => $invoice, 'until' => $until],
            [$this->documents->attachment($invoice, InvoiceEvent::Paid === $event)],
            $invoice->getNumber(),
            $day,
        );
    }

    public static function prefix(bool $act, \DateTimeImmutable $day): string
    {
        return ($act ? self::ACT_PREFIX : '').$day->format('Y').'-';
    }

    public static function numbered(string $prefix, int $ordinal): string
    {
        return $prefix.str_pad((string) $ordinal, self::DIGITS, '0', \STR_PAD_LEFT);
    }

    public static function ordinal(string $prefix, ?string $number): int
    {
        return null === $number || !str_starts_with($number, $prefix)
            ? 0
            : (int) substr($number, \strlen($prefix));
    }

    private function nextNumber(string $field, \DateTimeImmutable $day): string
    {
        $prefix = self::prefix('actNumber' === $field, $day);

        return self::numbered($prefix, self::ordinal($prefix, $this->invoices->lastNumber($field, $prefix)) + 1);
    }

    private function purpose(User $user, Organization $payer): string
    {
        return $this->keeper?->purpose($user, $payer)
            ?? t('invoices.purpose', ['inn' => $payer->getRequisites()->getInn()])->trans($this->translator);
    }
}

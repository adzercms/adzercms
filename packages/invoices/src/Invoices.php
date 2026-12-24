<?php

declare(strict_types=1);

namespace AdzerCMS\Invoices;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Contracts\Ui\Area;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Notice\Attachment;
use AdzerCMS\Core\Notice\Notifier;
use AdzerCMS\Core\Setting\Language;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Invoices\Entity\Invoice;
use AdzerCMS\Invoices\Repository\InvoiceRepository;
use AdzerCMS\Organizations\Entity\Organization;
use AdzerCMS\Organizations\Repository\OrganizationRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Contracts\Service\ResetInterface;
use Symfony\Contracts\Translation\TranslatableInterface;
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

    /**
     * @param iterable<InvoiceKeeper>  $keepers
     * @param iterable<InvoiceSubject> $subjects
     */
    public function __construct(
        private readonly InvoiceRepository $invoices,
        private readonly OrganizationRepository $organizations,
        private readonly InvoiceSettings $settings,
        private readonly Documents $documents,
        private readonly Notifier $notifier,
        private readonly Language $language,
        private readonly TranslatorInterface $translator,
        private readonly EntityManagerInterface $em,
        private readonly InvoiceSeries $series,
        #[AutowireIterator(InvoiceKeeper::class)]
        iterable $keepers,
        #[AutowireIterator(InvoiceSubject::class)]
        private readonly iterable $subjects = [],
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

    public function asksPurpose(): bool
    {
        return null === $this->keeper;
    }

    public function issue(
        User $user,
        Organization $payer,
        Organization $seller,
        string $amount,
        ?\DateTimeImmutable $day = null,
        ?string $purpose = null,
    ): Invoice {
        $invoice = $this->create($user, $payer, $seller, $amount, $this->purpose($user, $payer, $purpose), $day ?? now());
        $this->send($invoice);

        return $invoice;
    }

    public function bill(InvoiceSubject $subject, InvoiceContent $content, User $user, Organization $payer, Organization $seller): Invoice
    {
        return $this->create($user, $payer, $seller, $content->amount(), $content->purpose, now(), static fn (Invoice $invoice): Invoice => $invoice->bill($subject->key(), $content));
    }

    public function send(Invoice $invoice): void
    {
        $this->announce($invoice, InvoiceEvent::Issued);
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

            $invoice = $this->create($user, $payers[0], $sellers[0], $amount, $this->purpose($user, $payers[0]), $day);
        }

        $this->announce($invoice, InvoiceEvent::Issued, $until, $day);

        return $invoice;
    }

    /** @param (\Closure(Invoice): Invoice)|null $fill */
    private function create(User $user, Organization $payer, Organization $seller, string $amount, string $purpose, \DateTimeImmutable $day, ?\Closure $fill = null): Invoice
    {
        $date = $day->setTime(0, 0);

        return $this->em->wrapInTransaction(function () use ($user, $payer, $seller, $amount, $purpose, $date, $fill): Invoice {
            $invoice = new Invoice(
                $this->nextNumber('number', $date),
                $user,
                $payer,
                $seller,
                Money::normalize($amount),
                $this->settings->vatPercent(),
                $purpose,
                $date,
                $date->modify(sprintf('+%d days', $this->settings->dueDays())),
            );
            null === $fill || $fill($invoice);

            $this->em->persist($invoice);
            $this->em->flush();

            return $invoice;
        });
    }

    public function pay(Invoice $invoice, ?\DateTimeImmutable $day = null): ?Refusal
    {
        $date = ($day ?? now())->setTime(0, 0);
        $subject = $this->subject($invoice);
        if (null === $subject && null !== $invoice->getSubject()) {
            return new Refusal(t('invoices.refusal.subject'));
        }
        $owner = $subject ?? $this->keeper;

        $paid = $this->em->wrapInTransaction(function () use ($invoice, $date, $owner): ?Invoice {
            $locked = $this->em->find(Invoice::class, $invoice->getId(), LockMode::PESSIMISTIC_WRITE);

            if (null === $locked || $locked->isPaid()) {
                return null;
            }

            $locked->pay($locked->isActed() ? $this->nextNumber('actNumber', $date) : null, $date);
            $owner?->credit($locked);
            $this->em->flush();

            return $locked;
        });

        if (null === $paid) {
            return new Refusal(t('invoices.refusal.paid'));
        }

        $owner?->credited($paid);
        $this->announce($paid, InvoiceEvent::Paid);

        return null;
    }

    public function cancel(Invoice $invoice): ?Refusal
    {
        $subject = $this->subject($invoice);
        $cancelled = $this->em->wrapInTransaction(function () use ($invoice, $subject): bool {
            if (!$this->withdraw($invoice)) {
                return false;
            }
            $subject?->cancel($invoice);

            return true;
        });

        if (!$cancelled) {
            return new Refusal(t('invoices.refusal.settled'));
        }
        $subject?->cancelled($invoice);

        return null;
    }

    public function withdraw(Invoice $invoice): bool
    {
        return $this->em->wrapInTransaction(function () use ($invoice): bool {
            $locked = $this->em->find(Invoice::class, $invoice->getId(), LockMode::PESSIMISTIC_WRITE);

            if (true !== $locked?->isPending()) {
                return false;
            }

            $locked->cancel();

            return true;
        });
    }

    /**
     * @param list<Invoice> $invoices
     *
     * @return array<int, array{route: string, params: array<string, mixed>, label: TranslatableInterface}>
     */
    public function links(array $invoices, Area $area): array
    {
        $links = [];
        foreach ($this->subjects as $subject) {
            $billed = array_values(array_filter($invoices, static fn (Invoice $invoice): bool => $subject->key() === $invoice->getSubject()));
            $links += [] === $billed ? [] : $subject->links($billed, $area);
        }

        return $links;
    }

    /** @return list<string> */
    public function cancelOverdue(\DateTimeImmutable $day): array
    {
        $cancelled = array_filter($this->invoices->overdue($day), fn (Invoice $invoice): bool => null === $this->cancel($invoice));

        return array_values(array_map(static fn (Invoice $invoice): string => $invoice->getNumber(), $cancelled));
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
            InvoiceEvent::Paid === $event && null === $invoice->getActNumber() ? [] : [$this->language->speak(
                $invoice->getUser(),
                fn (): Attachment => $this->documents->attachment($invoice, InvoiceEvent::Paid === $event),
            )],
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

        return self::numbered($prefix, $this->series->next($prefix, self::ordinal($prefix, $this->invoices->lastNumber($field, $prefix))));
    }

    private function subject(Invoice $invoice): ?InvoiceSubject
    {
        foreach (null === $invoice->getSubject() ? [] : $this->subjects as $subject) {
            if ($subject->key() === $invoice->getSubject()) {
                return $subject;
            }
        }

        return null;
    }

    private function purpose(User $user, Organization $payer, ?string $named = null): string
    {
        return $this->keeper?->purpose($user, $payer)
            ?? $named
            ?? t('invoices.purpose', ['inn' => $payer->getRequisites()->getInn()])->trans($this->translator);
    }
}

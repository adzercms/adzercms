<?php

declare(strict_types=1);

namespace AdzerCMS\Invoices\Repository;

use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Repository\UserRepository;
use AdzerCMS\Core\Ui\Filter;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Core\Ui\Period;
use AdzerCMS\Invoices\Entity\Invoice;
use AdzerCMS\Invoices\InvoiceStatus;
use AdzerCMS\Organizations\Entity\Organization;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

/** @extends ServiceEntityRepository<Invoice> */
class InvoiceRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry, private readonly UserRepository $users)
    {
        parent::__construct($registry, Invoice::class);
    }

    public function searchQuery(string $term, ?User $user, Period $period): QueryBuilder
    {
        return $this->found($term, $user, $period, 'i.issuedAt', 'i.number');
    }

    // ACMS-INV-0061
    public function actsQuery(string $term, ?User $user, Period $period): QueryBuilder
    {
        return $this->found($term, $user, $period, 'i.paidAt', 'i.actNumber')->andWhere('i.actNumber IS NOT NULL');
    }

    private function found(string $term, ?User $user, Period $period, string $day, string $number): QueryBuilder
    {
        $builder = $period->narrow($this->createQueryBuilder('i')->join('i.user', 's')->addSelect('s'), $day);

        if (null !== $user) {
            $builder->andWhere('i.user = :user')->setParameter('user', $user);
        }

        if ('' !== trim($term)) {
            $fields = [$number, 'i.payerRequisites.name', 'i.payerRequisites.inn'];
            $builder->andWhere(null === $user ? $this->users->matchTerm($builder, 's', $term, fields: $fields) : Filter::matching($builder, $term, $fields));
        }

        return $builder;
    }

    /** @return array{issued: string, paid: string, pending: string} */
    public function totals(?User $user, Period $period): array
    {
        $builder = $period->narrow($this->createQueryBuilder('i'), 'i.issuedAt')
            ->select('i.status AS status, COALESCE(SUM(i.amount), 0) AS amount')
            ->groupBy('i.status');

        if (null !== $user) {
            $builder->andWhere('i.user = :user')->setParameter('user', $user);
        }

        /** @var list<array{status: InvoiceStatus, amount: string}> $rows */
        $rows = $builder->getQuery()->getResult();
        $sums = [];
        foreach ($rows as $row) {
            $sums[$row['status']->value] = Money::normalize($row['amount']);
        }

        return [
            'issued' => Money::add($sums[InvoiceStatus::Pending->value] ?? '0', $sums[InvoiceStatus::Paid->value] ?? '0'),
            'paid' => $sums[InvoiceStatus::Paid->value] ?? '0.00',
            'pending' => $sums[InvoiceStatus::Pending->value] ?? '0.00',
        ];
    }

    public function pendingCount(?User $user): int
    {
        $builder = $this->createQueryBuilder('i')
            ->select('COUNT(i.id)')
            ->where('i.status = :status')
            ->setParameter('status', InvoiceStatus::Pending);

        if (null !== $user) {
            $builder->andWhere('i.user = :user')->setParameter('user', $user);
        }

        return (int) $builder->getQuery()->getSingleScalarResult();
    }

    public function pending(User $user): ?Invoice
    {
        return $this->createQueryBuilder('i')
            ->where('i.user = :user AND i.status = :status AND i.subject IS NULL')
            ->setParameter('user', $user)
            ->setParameter('status', InvoiceStatus::Pending)
            ->orderBy('i.id', \SortDirection::Descending)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /** @return list<Invoice> */
    public function pendingOf(string $inn, string $amount): array
    {
        return $this->createQueryBuilder('i')
            ->where('i.payerRequisites.inn = :inn AND i.status = :status AND i.amount = :amount')
            ->setParameter('inn', $inn)
            ->setParameter('status', InvoiceStatus::Pending)
            ->setParameter('amount', $amount)
            ->setMaxResults(2)
            ->getQuery()
            ->getResult();
    }

    /** @return list<Invoice> */
    public function payable(string $amount): array
    {
        return $this->createQueryBuilder('i')
            ->where('i.status IN (:statuses) AND i.amount = :amount')
            ->setParameter('statuses', [InvoiceStatus::Pending->value, InvoiceStatus::Cancelled->value])
            ->setParameter('amount', $amount)
            ->orderBy('i.issuedAt', \SortDirection::Descending)
            ->addOrderBy('i.id', \SortDirection::Descending)
            ->getQuery()
            ->getResult();
    }

    public function lastPaidAmount(User $user): ?string
    {
        $amount = $this->createQueryBuilder('i')
            ->select('i.amount')
            ->where('i.user = :user AND i.status = :status AND i.subject IS NULL')
            ->setParameter('user', $user)
            ->setParameter('status', InvoiceStatus::Paid)
            ->orderBy('i.paidAt', \SortDirection::Descending)
            ->addOrderBy('i.id', \SortDirection::Descending)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        return \is_array($amount) ? Money::normalize((string) $amount['amount']) : null;
    }

    /** @return list<Invoice> */
    public function overdue(\DateTimeImmutable $day): array
    {
        return $this->createQueryBuilder('i')
            ->where('i.status = :status AND i.dueAt < :day')
            ->setParameter('status', InvoiceStatus::Pending)
            ->setParameter('day', $day->setTime(0, 0))
            ->orderBy('i.id')
            ->getQuery()
            ->getResult();
    }

    public function lastNumber(string $field, string $prefix): ?string
    {
        $number = $this->createQueryBuilder('i')
            ->select('i.'.$field)
            ->where('i.'.$field.' LIKE :prefix')
            ->setParameter('prefix', $prefix.'%')
            ->orderBy('i.'.$field, \SortDirection::Descending)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        return \is_array($number) ? (string) $number[$field] : null;
    }

    /** @return list<array{date: \DateTimeImmutable, name: TranslatableInterface, debit: string, credit: string}> */
    public function statement(Organization $payer, \DateTimeImmutable $since, \DateTimeImmutable $until): array
    {
        $rows = [];

        foreach ($this->issued($payer, $since, $until) as $invoice) {
            $rows[] = [
                'date' => $invoice->getIssuedAt(),
                'name' => t('invoices.document.statement_invoice', ['number' => $invoice->getNumber()]),
                'debit' => $invoice->getAmount(),
                'credit' => '0.00',
            ];
        }

        foreach ($this->settled($payer, $since, $until) as $invoice) {
            $rows[] = [
                'date' => $invoice->getPaidAt() ?? $invoice->getIssuedAt(),
                'name' => t('invoices.document.statement_payment', ['number' => $invoice->getNumber()]),
                'debit' => '0.00',
                'credit' => $invoice->getAmount(),
            ];
        }

        usort($rows, static fn (array $left, array $right): int => $left['date'] <=> $right['date']);

        return $rows;
    }

    public function opening(Organization $payer, \DateTimeImmutable $since): string
    {
        $debit = $this->sum($payer, 'i.issuedAt < :until', ['until' => $since], InvoiceStatus::Cancelled, false);
        $credit = $this->sum($payer, 'i.paidAt < :until', ['until' => $since], InvoiceStatus::Paid, true);

        return Money::sub($debit, $credit);
    }

    /** @return list<Invoice> */
    private function issued(Organization $payer, \DateTimeImmutable $since, \DateTimeImmutable $until): array
    {
        return $this->createQueryBuilder('i')
            ->where('i.payer = :payer AND i.status <> :cancelled')
            ->andWhere('i.issuedAt >= :since AND i.issuedAt < :until')
            ->setParameter('payer', $payer)
            ->setParameter('cancelled', InvoiceStatus::Cancelled)
            ->setParameter('since', $since)
            ->setParameter('until', $until)
            ->orderBy('i.issuedAt', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    /** @return list<Invoice> */
    private function settled(Organization $payer, \DateTimeImmutable $since, \DateTimeImmutable $until): array
    {
        return $this->createQueryBuilder('i')
            ->where('i.payer = :payer AND i.status = :paid')
            ->andWhere('i.paidAt >= :since AND i.paidAt < :until')
            ->setParameter('payer', $payer)
            ->setParameter('paid', InvoiceStatus::Paid)
            ->setParameter('since', $since)
            ->setParameter('until', $until)
            ->orderBy('i.paidAt', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    /** @param array<string, \DateTimeImmutable> $parameters */
    private function sum(Organization $payer, string $window, array $parameters, InvoiceStatus $status, bool $only): string
    {
        $builder = $this->createQueryBuilder('i')
            ->select('COALESCE(SUM(i.amount), 0)')
            ->where('i.payer = :payer')
            ->andWhere($window)
            ->andWhere($only ? 'i.status = :status' : 'i.status <> :status')
            ->setParameter('payer', $payer)
            ->setParameter('status', $status);

        foreach ($parameters as $name => $value) {
            $builder->setParameter($name, $value);
        }

        return Money::normalize((string) $builder->getQuery()->getSingleScalarResult());
    }
}

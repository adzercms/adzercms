<?php

declare(strict_types=1);

namespace AdzerCMS\Invoices;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Invoices\Entity\Inflow;
use AdzerCMS\Invoices\Entity\Invoice;
use AdzerCMS\Invoices\Repository\InflowRepository;
use AdzerCMS\Invoices\Repository\InvoiceRepository;
use AdzerCMS\Organizations\Entity\Organization;
use AdzerCMS\Organizations\Repository\OrganizationRepository;
use AdzerCMS\Payments\Repository\PaymentRepository;
use Doctrine\ORM\EntityManagerInterface;

use function Symfony\Component\Translation\t;

final class Inflows
{
    public const WINDOW_DAYS = 3;

    private const NUMBER = '/(?<![\p{L}\d])('.Invoices::NUMBER.')(?!\d)/u';
    private const INVOICE = '/(?<!\p{L})(?:сч(?:[её]т[\p{L}-]*|\.)?|invoice\p{L}*)[^\p{L}\d]*(?:(?:на\s+оплату|no\.?)[^\p{L}\d]*)?\d/iu';
    private const WORD = '/[\p{L}\d_-]*\d[\p{L}\d_-]*/u';
    private const OPERATION_LENGTH = 6;

    public function __construct(
        private readonly Bank $bank,
        private readonly OrganizationRepository $organizations,
        private readonly InflowRepository $inflows,
        private readonly InvoiceRepository $records,
        private readonly Invoices $invoices,
        private readonly EntityManagerInterface $em,
        private readonly ?PaymentRepository $payments = null,
    ) {
    }

    /** @return array{paid: list<string>, waiting: int} */
    public function read(\DateTimeImmutable $now): array
    {
        $bank = $this->bank->module();
        $paid = [];
        $waiting = 0;

        if (null === $bank || !$bank->ready()) {
            return ['paid' => $paid, 'waiting' => $waiting];
        }

        $today = $now->setTime(0, 0);
        $operator = $this->organizations->ofOperator();
        $found = [];

        try {
            $bank->maintain($now);

            foreach (self::accounts($operator) as $account) {
                for ($back = 0; $back <= self::WINDOW_DAYS; ++$back) {
                    array_push($found, ...$bank->inflows($account, $today->modify(sprintf('-%d days', $back)), 0 === $back));
                }
            }
        } catch (BankFailed $failure) {
            $this->bank->failed($failure);

            throw $failure;
        }

        $this->bank->recovered();
        $pending = $this->inflows->waiting();
        $clients = $this->organizations->userNamesByInn(array_values(array_unique(array_filter([
            ...array_map(static fn (BankInflow $inflow): ?string => $inflow->payerInn, $found),
            ...array_map(static fn (Inflow $inflow): ?string => $inflow->getPayerInn(), $pending),
        ]))));

        $own = self::inns($operator);

        foreach ([...$pending, ...$this->fresh($found, $clients)] as $inflow) {
            $this->em->persist($inflow);
            $transfer = isset($own[(string) $inflow->getPayerInn()]);
            $matched = !$transfer && $this->reconcile($inflow);
            $invoice = $inflow->getInvoice();

            if (!$inflow->isWaiting()) {
                if (null !== $invoice) {
                    $paid[] = $invoice->getNumber();
                }
            } elseif ($matched || (!$transfer && isset($clients[(string) $inflow->getPayerInn()]) && !self::foreign($inflow->getPurpose()))) {
                ++$waiting;
            } else {
                $this->em->remove($inflow);
            }
        }

        $this->em->flush();

        return ['paid' => $paid, 'waiting' => $waiting];
    }

    public function bind(Inflow $inflow, ?Invoice $invoice): ?Refusal
    {
        if (!$inflow->isWaiting()) {
            return new Refusal(t('invoices.refusal.inflow_settled'));
        }
        if (null === $invoice) {
            return new Refusal(t('invoices.refusal.no_invoice'));
        }
        if (!self::same($invoice, $inflow)) {
            return new Refusal(t('invoices.refusal.other_amount'));
        }

        return $this->settle($inflow, $invoice);
    }

    public function resolve(Inflow $inflow): ?Refusal
    {
        if (!$inflow->isWaiting()) {
            return new Refusal(t('invoices.refusal.inflow_settled'));
        }

        $inflow->resolve();
        $this->em->flush();

        return null;
    }

    /**
     * @param list<Organization> $operator
     *
     * @return list<string>
     */
    private static function accounts(array $operator): array
    {
        $accounts = [];

        foreach ($operator as $organization) {
            $account = trim((string) $organization->getRequisites()->getBankAccount());

            if ($organization->isActive() && '' !== $account) {
                $accounts[$account] = $account;
            }
        }

        return array_values($accounts);
    }

    /**
     * @param list<Organization> $operator
     *
     * @return array<string, true>
     */
    private static function inns(array $operator): array
    {
        $inns = [];

        foreach ($operator as $organization) {
            $inn = trim($organization->getRequisites()->getInn());

            if ('' !== $inn) {
                $inns[$inn] = true;
            }
        }

        return $inns;
    }

    private static function foreign(string $purpose): bool
    {
        return 1 !== preg_match(self::NUMBER, $purpose) && 1 === preg_match(self::INVOICE, $purpose);
    }

    /**
     * @param list<BankInflow>      $found
     * @param array<string, string> $clients
     *
     * @return list<Inflow>
     */
    private function fresh(array $found, array $clients): array
    {
        $known = array_flip($this->inflows->known(array_map(static fn (BankInflow $inflow): string => $inflow->uid, $found)));
        $fresh = [];

        foreach ($found as $inflow) {
            if (!isset($known[$inflow->uid])) {
                $known[$inflow->uid] = true;
                $client = $clients[(string) $inflow->payerInn] ?? null;
                $fresh[] = new Inflow(null === $client ? $inflow : $inflow->named($client));
            }
        }

        return $fresh;
    }

    private function reconcile(Inflow $inflow): bool
    {
        if (1 === preg_match(self::NUMBER, $inflow->getPurpose(), $found)) {
            $invoice = $this->records->findOneBy(['number' => $found[1]]);

            if (null !== $invoice) {
                if (!$invoice->isPaid() && self::same($invoice, $inflow)) {
                    $this->settle($inflow, $invoice);
                }

                return true;
            }
        }

        if ($this->acquired($inflow)) {
            $inflow->acquire();

            return true;
        }

        $inn = $inflow->getPayerInn();
        $candidates = null === $inn ? [] : $this->records->pendingOf($inn, $inflow->getAmount());

        if (1 === \count($candidates)) {
            $this->settle($inflow, $candidates[0]);

            return true;
        }

        return false;
    }

    private function acquired(Inflow $inflow): bool
    {
        if (null === $this->payments) {
            return false;
        }

        preg_match_all(self::WORD, $inflow->getPurpose(), $found);
        $payment = $this->payments->confirmedOf(array_values(array_filter(
            $found[0],
            static fn (string $word): bool => mb_strlen($word) >= self::OPERATION_LENGTH,
        )));

        return null !== $payment && Money::compare($inflow->getAmount(), $payment->getAmount()) <= 0;
    }

    private function settle(Inflow $inflow, Invoice $invoice): ?Refusal
    {
        $refusal = $this->invoices->pay($invoice, $inflow->getDay());

        if (null === $refusal) {
            $inflow->settle($invoice);
            $this->em->flush();
        }

        return $refusal;
    }

    private static function same(Invoice $invoice, Inflow $inflow): bool
    {
        return 0 === Money::compare($invoice->getAmount(), $inflow->getAmount());
    }
}

<?php

declare(strict_types=1);

namespace AdzerCMS\Balance\Tests;

use AdzerCMS\Balance\Advances;
use AdzerCMS\Balance\Entity\LedgerEntry;
use AdzerCMS\Balance\EntryKind;
use AdzerCMS\Balance\LedgerKind;
use AdzerCMS\Balance\Tests\Fixture\PurchaseKind;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Payments\Closings;
use AdzerCMS\Payments\Entity\Closing;
use AdzerCMS\Payments\Entity\Payment;
use AdzerCMS\Payments\ItemSubject;
use AdzerCMS\Payments\Repository\ClosingRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

final class AdvancesTest extends SchemaTestCase
{
    use Accounts;

    private const PHONE = '79990000000';

    #[Group('ACMS-BAL-0016')]
    #[Group('ACMS-BILL-0111')]
    #[Group('ACMS-BILL-0195')]
    public function testHandedOverPurchaseClosesEachAdvanceWithItsPartOfTheItems(): void
    {
        $user = $this->record('79990000010');
        $this->move($user, EntryKind::Adjustment, '100', '2026-10-01');
        $first = $this->advance($user, '300', '2026-10-02');
        $second = $this->advance($user, '1000', '2026-10-03');
        $this->move($user, PurchaseKind::Purchase, '-850', '2026-10-04', subject: 7);
        $this->move($user, PurchaseKind::Purchase, '-200', '2026-10-05', subject: 8);

        for ($run = 0; $run < 2; ++$run) {
            self::assertNull($this->handOver($user, 7, [
                ['name' => 'Mug', 'quantity' => 2, 'price' => '250.00', 'subject' => ItemSubject::Goods->value],
                ['name' => 'Plate', 'quantity' => 3, 'price' => '100.00', 'subject' => ItemSubject::Goods->value],
                ['name' => 'Delivery', 'quantity' => 1, 'price' => '50.00', 'subject' => ItemSubject::Service->value],
            ]));
        }

        self::assertSame([
            [$first->getId(), 'purchase', '7', '300.00', [['Mug', 1, '150.00', 'goods'], ['Mug', 1, '150.00', 'goods']]],
            [$second->getId(), 'purchase', '7', '450.00', [['Mug', 1, '100.00', 'goods'], ['Plate', 3, '100.00', 'goods'], ['Delivery', 1, '50.00', 'service']]],
        ], $this->closings(), 'the money without an advance receipt takes its part of the items without a closing');
    }

    #[Group('ACMS-BAL-0018')]
    #[Group('ACMS-BILL-0195')]
    #[Group('ACMS-SHOP-0301')]
    #[Group('ACMS-US-0108')]
    public function testPurchaseInAnotherCurrencyClosesItsPartOfTheRublesPaid(): void
    {
        $user = $this->record('79990000010');
        $rubles = $this->advance($user, '900', '2026-10-01');
        $payment = $this->advance($user, '1000', '2026-10-02', '30');
        $this->move($user, PurchaseKind::Purchase, '-10', '2026-10-03', subject: 7, currency: 'USD');
        $this->move($user, PurchaseKind::Purchase, '-20', '2026-10-04', subject: 8, currency: 'USD');

        self::assertNull($this->handOver($user, 7, [['name' => 'Mug', 'quantity' => 3, 'price' => '3.00'], ['name' => 'Spoon', 'quantity' => 1, 'price' => '1.00']]));
        self::assertNull($this->handOver($user, 8, [['name' => 'Plate', 'quantity' => 2, 'price' => '10.00']]));

        self::assertSame([
            [$payment->getId(), 'purchase', '7', '333.33', [['Mug', 3, '100.00', null], ['Spoon', 1, '33.33', null]]],
            [$payment->getId(), 'purchase', '8', '666.67', [['Plate', 1, '333.34', null], ['Plate', 1, '333.33', null]]],
        ], $this->closings(), 'the closings of a wholly spent payment make its sum to a kopeck');
        self::assertNotSame($rubles->getId(), $payment->getId(), 'rubles of the user pay for no purchase in dollars');
    }

    #[Group('ACMS-BAL-0015')]
    #[Group('ACMS-BILL-0111')]
    #[Group('ACMS-PAY-0057')]
    public function testReturnedPurchaseGivesItsAdvanceBackForTheNextOne(): void
    {
        $user = $this->record('79990000010');
        $first = $this->advance($user, '300', '2026-10-02');
        $second = $this->advance($user, '300', '2026-10-03');
        $mug = [['name' => 'Mug', 'quantity' => 1, 'price' => '300.00']];
        $this->move($user, PurchaseKind::Purchase, '-300', '2026-10-04', subject: 7);
        $this->handOver($user, 7, $mug);
        self::service(ClosingRepository::class)->findOneBy(['number' => '7'])?->send();
        $this->em->flush();

        self::service(Closings::class)->reopen('purchase', '7', true);
        $this->move($user, PurchaseKind::Purchase, '300', '2026-10-05', subject: 7);
        foreach ([8, 9] as $day => $subject) {
            $this->move($user, PurchaseKind::Purchase, '-300', '2026-10-1'.$day, subject: $subject);
            $this->handOver($user, $subject, $mug);
        }

        self::assertSame(
            [[$first->getId(), '7'], [$second->getId(), '8'], [$first->getId(), '9']],
            array_map(static fn (array $closing): array => [$closing[0], $closing[2]], $this->closings()),
        );
    }

    /** @param list<array{LedgerKind, string, string, bool}> $movements */
    #[Group('ACMS-BAL-0017')]
    #[Group('ACMS-BILL-0111')]
    #[Group('ACMS-BILL-0195')]
    #[DataProvider('periods')]
    public function testPeriodClosesWhatTheAdvancePaidOfTheNamedKinds(array $movements, ?string $closed): void
    {
        $user = $this->record('79990000010');
        foreach ($movements as [$kind, $amount, $at, $advance]) {
            $advance ? $this->advance($user, $amount, $at) : $this->move($user, $kind, $amount, $at);
        }

        $run = self::service(Advances::class)->period([PurchaseKind::Purchase], 'service', '2026-10', new \DateTimeImmutable('2026-11-01'), 'Hosting');

        self::assertSame([], $run['failures']);
        self::assertSame(null === $closed ? [] : [['service', '2026-10', $closed]], array_map(static fn (array $closing): array => \array_slice($closing, 1, 3), $this->closings()));
    }

    /** @return iterable<string, array{list<array{LedgerKind, string, string, bool}>, ?string}> */
    public static function periods(): iterable
    {
        yield 'older money without an advance receipt is spent first' => [[
            [EntryKind::Payment, '300', '2026-09-01', false],
            [EntryKind::Payment, '1000', '2026-09-30', true],
            [PurchaseKind::Purchase, '-200', '2026-10-02', false],
            [PurchaseKind::Purchase, '-300', '2026-10-10', false],
        ], '200.00'];
        yield 'the debt is paid by the next advance' => [[
            [PurchaseKind::Purchase, '-100', '2026-10-05', false],
            [EntryKind::Payment, '500', '2026-10-10', true],
            [PurchaseKind::Purchase, '-50', '2026-10-20', false],
        ], '150.00'];
        yield 'the adjustment and the carryover take money without a closing' => [[
            [EntryKind::Carryover, '-100', '2026-09-01', false],
            [EntryKind::Payment, '500', '2026-10-01', true],
            [EntryKind::Adjustment, '-200', '2026-10-02', false],
            [PurchaseKind::Purchase, '-150', '2026-10-05', false],
        ], '150.00'];
        yield 'the next period waits' => [[
            [EntryKind::Payment, '500', '2026-10-01', true],
            [PurchaseKind::Purchase, '-150', '2026-11-01', false],
        ], null];
    }

    /** @param list<array{name: string, quantity: int, price: string, subject?: 'goods'|'service'}> $items */
    private function handOver(User $user, int $subject, array $items): mixed
    {
        return self::service(Advances::class)->handOver($user, PurchaseKind::Purchase, $subject, $items, self::PHONE, null);
    }

    private function advance(User $user, string $amount, string $at, ?string $dollars = null): Payment
    {
        $payment = (new Payment([], $amount, 'page', 'Top-up', self::PHONE, null, null, 'https://village.example.org/', new \DateInterval('P1D')))
            ->confirm($amount, null)
            ->markAdvance(true);
        $this->em->persist($payment);
        $this->move($user, EntryKind::Payment, $dollars ?? $amount, $at, $payment, currency: null === $dollars ? Money::CURRENCY : 'USD');

        return $payment;
    }

    private function move(User $user, LedgerKind $kind, string $amount, string $at, ?Payment $payment = null, ?int $subject = null, string $currency = Money::CURRENCY): void
    {
        $this->em->persist(new LedgerEntry($user, $kind, $amount, 'Movement', new \DateTimeImmutable($at), $payment, subject: $subject, currency: $currency));
        $this->em->flush();
    }

    /** @return list<array{?int, string, string, string, list<array{string, int, string, ?string}>}> */
    private function closings(): array
    {
        return array_map(static fn (Closing $closing): array => [
            $closing->getPayment()->getId(),
            $closing->getSeries(),
            $closing->getNumber(),
            $closing->getAmount(),
            array_map(static fn (array $item): array => [$item['name'], $item['quantity'], $item['price'], $item['subject'] ?? null], $closing->getItems()),
        ], self::service(ClosingRepository::class)->findBy([], ['id' => 'ASC']));
    }
}

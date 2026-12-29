<?php

declare(strict_types=1);

namespace AdzerCMS\Balance\Tests;

use AdzerCMS\Balance\BalanceAccounts;
use AdzerCMS\Balance\BalanceEvent;
use AdzerCMS\Balance\BalanceSettings;
use AdzerCMS\Balance\Currencies;
use AdzerCMS\Balance\Ledger;
use AdzerCMS\Balance\Repository\LedgerEntryRepository;
use AdzerCMS\Balance\SuggestedTopUp;
use AdzerCMS\Balance\Tests\Fixture\Fee;
use AdzerCMS\Balance\TopUps;
use AdzerCMS\Balance\TopUpSums;
use AdzerCMS\BankTransfer\BankTransferService;
use AdzerCMS\Core\Entity\Notice;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Notice\Notifier;
use AdzerCMS\Core\Setting\Language;
use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\Delivery;
use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\Core\Text\ValueSections;
use AdzerCMS\Core\Ui\Entries;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Payments\Acquiring\PaymentOffer;
use AdzerCMS\Payments\Entity\Payment;
use AdzerCMS\Payments\PaymentService;
use AdzerCMS\Payments\PaymentStatus;
use AdzerCMS\Payments\Repository\PaymentRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

final class TopUpTest extends SchemaTestCase
{
    use Accounts;
    use Balances;
    use Configuration;
    use Delivery;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->acquire();
        $this->user = $this->record('79990000010', 'buyer@example.org');
    }

    #[Group('ACMS-BILL-0053')]
    #[Group('ACMS-BILL-0102')]
    #[Group('ACMS-BILL-0103')]
    #[Group('ACMS-BILL-0110')]
    #[Group('ACMS-US-0081')]
    public function testOrderIsAPaymentOfTheAccountInWholeRublesNotBelowTheMinimum(): void
    {
        $payment = $this->topUp($this->user, '250.40');
        $item = self::phrase('balance.top_up.item', ['number' => 'u000001']);

        self::assertSame(['u000001', '251.00', $item, 'http://localhost/payment'], [$payment->getPayer(), $payment->getAmount(), $payment->getDescription(), $payment->getBack()]);
        self::assertSame([['name' => $item, 'price' => '251.00', 'quantity' => 1]], array_map(static function (array $line): array {
            ksort($line);

            return $line;
        }, $payment->getItems()));

        $this->configure([BalanceSettings::MIN_AMOUNT => '300', BalanceSettings::PRESETS => '500, 100, 300, 500, text']);
        self::assertSame('300.00', $this->topUp($this->user, '10')->getAmount());
        self::assertSame(['500.00', '300.00'], self::service(TopUps::class)->presets(), 'presets keep the order of the operator without the ones below the minimum');
        self::assertSame(['min_top_up' => '300', 'top_up' => 'http://localhost/payment'], self::service(ValueSections::class)->section('balance'));
    }

    #[Group('ACMS-BAL-0021')]
    #[Group('ACMS-US-0081')]
    public function testRepeatedTopUpOpensTheAwaitingPaymentAndAnotherAmountReplacesIt(): void
    {
        self::mockTime('2026-08-10 10:00');
        $first = $this->topUp($this->user, '2000');
        $again = self::service(TopUps::class)->order($this->user, '2000', BankTransferService::METHOD, back: 'http://localhost/services');
        self::assertInstanceOf(Payment::class, $again);
        self::assertSame([$first->getNumber(), 'http://localhost/services'], [$again->getNumber(), $again->getBack()], 'the repeat returns to the page it was asked from');

        $other = $this->topUp($this->user, '500');
        self::assertSame([PaymentStatus::Cancelled, PaymentStatus::Pending], [$this->reread($first)->getStatus(), $this->reread($other)->getStatus()]);

        self::confirm($first, 'op-1');
        self::assertSame('2000.00', $this->account($this->user)->getBalance(), 'money of the replaced payment is still credited');

        self::mockTime('2026-08-13 10:00');
        self::assertNotSame($other->getNumber(), $this->topUp($this->user, '500')->getNumber(), 'a payment past its term is not opened');
    }

    #[Group('ACMS-BILL-0109')]
    #[Group('ACMS-US-0081')]
    public function testOrderNeedsAContactForTheReceipt(): void
    {
        $user = $this->record('79990000011')->setPhone(null);

        self::assertSame(
            self::phrase('balance.refusal.contactless'),
            self::reason(self::service(TopUps::class)->order($user, '100', BankTransferService::METHOD)),
        );
        self::assertSame([], self::service(PaymentRepository::class)->findAll());
    }

    /** @return iterable<string, array{list<string>, string, array<string, string>, ?string, string}> */
    public static function suggestions(): iterable
    {
        $presets = [BalanceSettings::PRESETS => '1000, 500'];
        yield 'nothing set' => [[], '0', [], null, '100.00'];
        yield 'the lowest preset' => [[], '700', $presets, null, '500.00'];
        yield 'debt on top' => [[], '-120.50', $presets, null, '700.00'];
        yield 'fee of a module' => [['0', '830'], '-10', $presets, null, '900.00'];
        yield 'default amount' => [[], '0', $presets + [BalanceSettings::DEFAULT_AMOUNT => '1500'], null, '1500.00'];
        yield 'shortage of an interrupted action' => [[], '0', $presets, '2442.00', '2500.00'];
    }

    /**
     * @param list<string>          $fees
     * @param array<string, string> $settings
     */
    #[DataProvider('suggestions')]
    #[Group('ACMS-BAL-0005')]
    #[Group('ACMS-US-0081')]
    public function testSuggestedAmount(array $fees, string $balance, array $settings, ?string $short, string $expected): void
    {
        $this->configure($settings);
        if (!Money::isZero($balance)) {
            $this->fund($this->user, $balance);
        }

        self::assertSame($expected, $this->suggesting(array_map(static fn (string $fee): SuggestedTopUp => new Fee($fee), $fees))->suggested($this->user, $short));
    }

    #[Group('ACMS-BILL-0104')]
    #[Group('ACMS-BILL-0170')]
    #[Group('ACMS-BAL-0009')]
    #[Group('ACMS-US-0081')]
    #[Group('ACMS-US-0082')]
    public function testConfirmedPaymentIsCreditedAndItsRevocationTakesItBack(): void
    {
        $this->configure(self::MAIL);
        self::mockTime('2026-08-10 10:00');
        self::confirm($this->topUp($this->user, '300'), 'op-1');
        self::mockTime('2026-08-10 11:00');
        $payment = $this->topUp($this->user, '500');
        self::confirm($payment, 'op-2');
        self::confirm($payment, 'op-2');

        $account = $this->account($this->user);
        self::assertSame(['800.00', '2026-08-10 11:00'], [$account->getBalance(), $account->getLastPaymentAt()?->format('Y-m-d H:i')]);
        $entry = self::service(LedgerEntryRepository::class)->findOneBy(['payment' => $payment]) ?? self::fail('the payment has no movement');

        self::assertNull(self::service(TopUps::class)->revoke($entry));

        $account = $this->account($this->user);
        self::assertSame(['300.00', '2026-08-10 10:00'], [$account->getBalance(), $account->getLastPaymentAt()?->format('Y-m-d H:i')]);
        self::assertSame(PaymentStatus::Pending, $this->reread($payment)->getStatus());
        self::assertNull(self::service(LedgerEntryRepository::class)->findOneBy(['payment' => $payment]));
        self::assertSame([2, 1], array_map(
            fn (BalanceEvent $event): int => $this->em->getRepository(Notice::class)->count(['user' => $this->user, 'event' => $event->key()]),
            BalanceEvent::cases(),
        ));

        $manual = self::service(Ledger::class)->credit($this->user, '10', 'Invoice 5');
        self::assertSame(self::phrase('balance.refusal.unrevocable'), self::reason(self::service(TopUps::class)->revoke($manual)));
    }

    #[Group('ACMS-BILL-0053')]
    public function testPaymentOfAnotherOwnerIsNotCredited(): void
    {
        $order = self::service(PaymentService::class)->order([['name' => 'Tea', 'quantity' => 1, 'price' => '100.00']], BankTransferService::METHOD, 'Order 7', '79990000010', null, 'http://localhost/order');
        self::assertInstanceOf(Payment::class, $order);
        self::assertInstanceOf(PaymentOffer::class, self::service(PaymentService::class)->start($order));

        self::confirm($order, 'op-3');

        self::assertSame(PaymentStatus::Confirmed, $this->reread($order)->getStatus());
        self::assertSame('0.00', $this->account($this->user)->getBalance());
    }

    /** @param list<SuggestedTopUp> $suggestions */
    private function suggesting(array $suggestions): TopUps
    {
        return new TopUps(
            self::service(PaymentService::class),
            self::service(LedgerEntryRepository::class),
            self::service(Ledger::class),
            self::service(BalanceAccounts::class),
            self::service(BalanceSettings::class),
            self::service(Currencies::class),
            self::service(TopUpSums::class),
            $this->em,
            self::service(Language::class),
            self::service(Notifier::class),
            self::service(UrlGeneratorInterface::class),
            self::service(Entries::class),
            self::service(TranslatorInterface::class),
            $suggestions,
        );
    }
}

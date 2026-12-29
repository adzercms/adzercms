<?php

declare(strict_types=1);

namespace AdzerCMS\Balance\Tests;

use AdzerCMS\Balance\BalanceAccounts;
use AdzerCMS\Balance\BalanceAdjusted;
use AdzerCMS\Balance\BalanceCrediting;
use AdzerCMS\Balance\BalanceRevoking;
use AdzerCMS\Balance\Entity\LedgerEntry;
use AdzerCMS\Balance\EntryKind;
use AdzerCMS\Balance\EntryKinds;
use AdzerCMS\Balance\Kinds;
use AdzerCMS\Balance\Ledger;
use AdzerCMS\Balance\Migrations\Version20261016232000;
use AdzerCMS\Balance\Migrations\Version20261221231000;
use AdzerCMS\Balance\Migrations\Version20261226235000;
use AdzerCMS\Balance\Migrations\Version20261230003000;
use AdzerCMS\Balance\Numbering;
use AdzerCMS\Balance\Realtime\LiveBalances;
use AdzerCMS\Balance\Repository\BalanceAccountRepository;
use AdzerCMS\Balance\Repository\LedgerEntryRepository;
use AdzerCMS\Balance\Tests\Fixture\PurchaseKind;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Payments\Entity\Payment;
use AdzerCMS\Payments\PaymentService;
use AdzerCMS\Realtime\Tests\Heralded;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\DependencyFactory;
use Doctrine\Migrations\Version\Direction;
use Doctrine\Migrations\Version\ExecutionResult;
use Doctrine\Migrations\Version\Version;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\NullLogger;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

final class LedgerTest extends SchemaTestCase
{
    use Accounts;
    use Balances;
    use Configuration;
    use Heralded;

    /** @var list<array{class-string, int, string, bool}> */
    private array $events = [];

    #[Group('ACMS-BILL-0034')]
    #[Group('ACMS-BILL-0035')]
    public function testEveryUserGetsAnAccountWithTheNextNumber(): void
    {
        $accounts = self::service(BalanceAccounts::class);
        $first = $this->record('79990000010');
        $second = (new User())->setPhone('79990000011')->setPassword('hash');
        $third = (new User())->setPhone('79990000012')->setPassword('hash');
        $this->em->persist($second);
        $this->em->persist($third);
        $this->em->flush();

        self::assertSame(['u000001', 'u000002', 'u000003'], array_map($accounts->number(...), [$first, $second, $third]));
        self::assertSame([$second, $second, null], array_map($accounts->findByNumber(...), ['u000002', 'u02', '2']), 'a number shorter than the numbering is filled up');
        self::assertSame(['u00003' => $third->getId()], self::service(BalanceAccountRepository::class)->users(['u00003', 'u4']));
        self::assertSame('0.00', $this->account($first)->getBalance());

        $accounts->of($third)->renumber('u7');
        $this->em->flush();
        self::assertSame('u000008', $accounts->number($this->record('79990000013')), 'the next number follows the greatest one of the prefix');
        self::assertSame('s000001', Numbering::next('s', ['u000005', null, 'service']), 'numbers of another shape take no place');
    }

    #[Group('ACMS-BILL-0034')]
    public function testUserRegisteredWhileTheModuleWasOffGetsAnAccountOnFirstUse(): void
    {
        $user = $this->record('79990000010');
        $this->em->getConnection()->executeStatement('DELETE FROM balance_account');
        $this->em->clear();
        $user = $this->em->find(User::class, $user->getId()) ?? self::fail('the user is gone');

        self::assertSame('u000001', self::service(BalanceAccounts::class)->number($user));
        self::assertSame(1, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM balance_account'));
    }

    #[Group('ACMS-BILL-0034')]
    public function testMigrationOpensAccountsOfUsersRegisteredBeforeTheModule(): void
    {
        $connection = $this->em->getConnection();
        $connection->rollBack();
        try {
            $ids = [(int) $this->record('79990000010')->getId(), (int) $this->record('79990000011')->getId()];
            foreach (['ledger_entry', 'account_balance', 'balance_account'] as $table) {
                $connection->executeStatement('DROP TABLE '.$table);
            }
            $applied = self::service(DependencyFactory::class, 'doctrine.migrations.dependency_factory')->getMetadataStorage();
            foreach ([Version20261016232000::class, Version20261221231000::class, Version20261226235000::class] as $version) {
                $applied->complete(new ExecutionResult(new Version($version), Direction::DOWN));
            }

            $migrate = self::command('doctrine:migrations:migrate');
            $migrate->execute([], ['interactive' => false]);

            self::assertSame(Command::SUCCESS, $migrate->getStatusCode(), $migrate->getDisplay());
            self::assertSame(
                array_combine($ids, ['u000001', 'u000002']),
                array_column($connection->fetchAllAssociative('SELECT user_id, number FROM balance_account ORDER BY user_id'), 'number', 'user_id'),
            );
        } finally {
            self::remigrate();
        }
        $connection->beginTransaction();
    }

    #[Group('ACMS-BILL-0035')]
    #[Group('ACMS-BILL-0094')]
    public function testMigrationFillsUpShortNumbersWithTheirPaymentsAndLeavesTakenAndForeignOnes(): void
    {
        $numbers = ['u00042', 'u000007', 'u7', 'shop12'];
        $users = [];
        foreach ($numbers as $at => $number) {
            $users[] = $user = $this->record('7999000001'.$at);
            $this->account($user)->renumber($number);
            $this->em->persist(new Payment([], '100.00', 'page', 'Top-up', null, null, $number, '', new \DateInterval('P1D')));
        }
        $this->em->flush();
        $connection = $this->em->getConnection();
        $migration = new Version20261230003000($connection, new NullLogger());
        $migration->up(new Schema());
        foreach ($migration->getSql() as $query) {
            $connection->executeStatement($query->getStatement(), $query->getParameters());
        }

        $filled = ['u000042', 'u000007', 'u7', 'shop12'];
        $ids = array_map(static fn (User $user): int => (int) $user->getId(), $users);
        $logins = self::service(BalanceAccountRepository::class)->logins($ids);
        self::assertSame($filled, array_map(static fn (int $id): string => $logins[$id], $ids));
        self::assertSame($filled, $connection->fetchFirstColumn('SELECT payer FROM payment ORDER BY id'));
    }

    #[Group('ACMS-BILL-0046')]
    #[Group('ACMS-BAL-0004')]
    public function testMovementGoesByTheBalanceOfTheDatabaseNotOfTheLoadedAccount(): void
    {
        $user = $this->record('79990000010');
        $this->fund($user, '100.00');
        $this->em->getConnection()->update('account_balance', ['amount' => '150.00'], ['user_id' => $user->getId()]);

        $entry = self::service(Ledger::class)->record($user, EntryKind::Adjustment, '-30', 'Delivery', new \DateTimeImmutable('2026-08-10 10:00'));

        self::assertSame('120.00', $this->account($user)->getBalance(), 'a movement of a parallel request is kept');
        self::assertSame(['-30.00', 'adjustment', false], [$entry->getAmount(), $entry->getKind(), $entry->isManual()]);

        $this->em->getConnection()->update('account_balance', ['amount' => '200.00'], ['user_id' => $user->getId()]);
        self::service(Ledger::class)->append($entry, '-5', 'Packing');

        $entry = $this->reread($entry);
        self::assertSame(['-35.00', 'Delivery; Packing', '195.00'], [$entry->getAmount(), $entry->getDescription(), $this->account($user)->getBalance()]);
    }

    #[Group('ACMS-BAL-0012')]
    #[Group('ACMS-BAL-0018')]
    public function testMovementsOfACurrencyKeepTheirOwnBalance(): void
    {
        $user = $this->record('79990000010');
        $ledger = self::service(Ledger::class);
        $monday = new \DateTimeImmutable('2026-08-10 10:00');
        $friday = new \DateTimeImmutable('2026-08-14 10:00');

        $ledger->operator($user, EntryKind::Payment, '100', 'Cash', $monday);
        $dollars = $ledger->operator($user, EntryKind::Payment, '15.50', 'Cash', $friday, 'USD');
        $this->em->clear();
        $account = self::service(BalanceAccounts::class)->of($this->em->find(User::class, $user->getId()) ?? self::fail('the user is gone'));

        self::assertSame(['100.00', '15.50', '0.00'], [$account->getBalance(), $account->getBalance('USD'), $account->getBalance('EUR')]);
        self::assertSame(['RUB' => '100.00', 'USD' => '15.50'], $account->getBalances());
        self::assertEquals([$monday, $friday, null], [$account->getLastPaymentAt(), $account->getLastPaymentAt('USD'), $account->getLastPaymentAt('EUR')]);

        self::assertNull($ledger->withdraw($this->reread($dollars)));
        self::assertSame(['RUB' => '100.00'], $account->getBalances());
        self::assertNull($account->getLastPaymentAt('USD'));
    }

    #[Group('ACMS-BAL-0003')]
    public function testKindOfAModuleSaysWhetherItsMovementGoesToTheBalance(): void
    {
        $user = $this->record('79990000010');
        $kinds = new Kinds([new EntryKinds(), PurchaseKind::Purchase]);
        $ledger = new Ledger($this->em, self::service(LedgerEntryRepository::class), self::service(BalanceAccounts::class), $kinds, self::service(EventDispatcherInterface::class, 'event_dispatcher'));

        $ledger->record($user, PurchaseKind::Purchase, '-40', 'Order 7');
        $ledger->record($user, PurchaseKind::Gift, '15', 'Gift');

        self::assertSame('-40.00', $this->account($user)->getBalance());
        self::assertSame(['payment', 'adjustment', 'carryover', 'purchase', 'gift'], array_keys($kinds->labels()));
        self::assertTrue(self::service(Kinds::class)->of('purchase')->counted(), 'movements of a removed module stay in the balance');

        $this->expectException(\LogicException::class);
        (new Kinds([new EntryKinds(), new EntryKinds()]))->all();
    }

    #[Group('ACMS-BILL-0048')]
    public function testCarryoverExplainsTheBalanceWithoutMovingIt(): void
    {
        $user = $this->record('79990000010');
        $this->em->getConnection()->insert('account_balance', ['user_id' => $user->getId(), 'currency' => Money::CURRENCY, 'amount' => '70.00']);

        $entry = self::service(Ledger::class)->carryover($user, '70', 'Balance before the ledger', new \DateTimeImmutable('2026-08-10 10:00'));

        self::assertSame(['70.00', '70.00'], [$entry->getAmount(), $this->account($user)->getBalance()]);
    }

    #[Group('ACMS-BILL-0049')]
    #[Group('ACMS-BAL-0006')]
    #[Group('ACMS-BAL-0012')]
    #[Group('ACMS-US-0082')]
    public function testOnlyMovementOfTheOperatorIsAmendedAndWithdrawn(): void
    {
        $user = $this->record('79990000010');
        $ledger = self::service(Ledger::class);
        $outer = $this->em->getConnection()->getTransactionNestingLevel();
        $this->listen();
        $monday = new \DateTimeImmutable('2026-08-10 10:00');
        $friday = new \DateTimeImmutable('2026-08-14 10:00');

        $early = $ledger->operator($user, EntryKind::Payment, '100', 'Cash', $monday);
        $late = $ledger->operator($user, EntryKind::Payment, '50', 'Cash', $friday);
        self::assertEquals($friday, $this->account($user)->getLastPaymentAt());

        self::assertNull($ledger->amend($early, '110', 'Cash, corrected', $monday->modify('+1 day')));
        self::assertSame('160.00', $this->account($user)->getBalance());
        self::assertEquals($friday, $this->account($user)->getLastPaymentAt());

        $id = $late->getId();
        self::assertNull($ledger->withdraw($late));
        self::assertSame('110.00', $this->account($user)->getBalance());
        self::assertEquals($monday->modify('+1 day'), $this->account($user)->getLastPaymentAt(), 'the last payment goes by the movements left');
        self::assertNull(self::service(LedgerEntryRepository::class)->find($id));
        self::assertSame(array_fill(0, 4, [BalanceAdjusted::class, $outer]), array_map(static fn (array $event): array => [$event[0], $event[1]], $this->events), 'an operator change is announced after its commit');

        $gone = $ledger->operator($user, EntryKind::Adjustment, '5', 'Gift', $monday);
        $this->em->getConnection()->delete('ledger_entry', ['id' => $gone->getId()]);
        self::assertSame(self::phrase('balance.refusal.gone'), self::reason($ledger->withdraw($gone)));
        self::assertSame('115.00', $this->account($user)->getBalance(), 'a movement gone by a parallel request is not taken back twice');

        $module = $ledger->record($user, EntryKind::Adjustment, '-15', 'Delivery');
        self::assertSame(self::phrase('balance.refusal.automatic'), self::reason($ledger->amend($module, '-1', '', $monday)));
        self::assertSame(self::phrase('balance.refusal.automatic'), self::reason($ledger->withdraw($module)));
        self::assertSame('100.00', $this->account($user)->getBalance());
    }

    #[Group('ACMS-BAL-0006')]
    #[Group('ACMS-BILL-0170')]
    public function testCreditAndItsRevocationAreAnnouncedInsideTheTransaction(): void
    {
        $user = $this->record('79990000010');
        $ledger = self::service(Ledger::class);
        $outer = $this->em->getConnection()->getTransactionNestingLevel();
        $this->listen();

        $entry = $ledger->credit($user, '300', 'Invoice 5');
        $id = $entry->getId();
        self::assertNotNull($this->account($user)->getLastPaymentAt());
        $ledger->revoke($entry);

        self::assertSame([
            [BalanceCrediting::class, $outer + 1, '300.00', true],
            [BalanceRevoking::class, $outer + 1, '0.00', true],
        ], $this->events, 'a listener finds the balance moved and the movement in place');
        self::assertNull(self::service(LedgerEntryRepository::class)->find($id));
        self::assertNull($this->account($user)->getLastPaymentAt());
    }

    #[Group('ACMS-BAL-0009')]
    #[Group('ACMS-UI-0058')]
    #[Group('ACMS-US-0081')]
    public function testBalanceChangeReachesThePageOfItsOwner(): void
    {
        $this->acquire();
        $user = $this->record('79990000010');
        $this->herald(new LiveBalances(self::service(BalanceAccounts::class)));

        $this->fund($user, '10.00');
        $personal = array_unique($this->released(), \SORT_REGULAR);
        self::assertCount(1, $personal);

        $payment = $this->topUp($user, '500');
        $this->released();
        self::service(PaymentService::class)->cancel($payment);
        self::assertSame($personal, $this->released(), 'a payment cancelled by the operator leaves the page of its payer');
    }

    private function listen(): void
    {
        $dispatcher = self::service(EventDispatcherInterface::class, 'event_dispatcher');
        foreach ([BalanceCrediting::class, BalanceRevoking::class, BalanceAdjusted::class] as $event) {
            $dispatcher->addListener($event, function (BalanceCrediting|BalanceRevoking|BalanceAdjusted $happened): void {
                $user = $happened instanceof BalanceAdjusted ? $happened->user : $happened->entry->getUser();
                $connection = $this->em->getConnection();
                $this->events[] = [
                    $happened::class,
                    $connection->getTransactionNestingLevel(),
                    self::service(BalanceAccounts::class)->of($user)->getBalance(),
                    !$happened instanceof BalanceAdjusted && null !== $this->em->find(LedgerEntry::class, $happened->entry->getId()),
                ];
            });
        }
    }
}

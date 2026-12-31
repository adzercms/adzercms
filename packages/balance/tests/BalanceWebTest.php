<?php

declare(strict_types=1);

namespace AdzerCMS\Balance\Tests;

use AdzerCMS\Balance\BalanceAccounts;
use AdzerCMS\Balance\BalanceSettings;
use AdzerCMS\Balance\EntryKind;
use AdzerCMS\Balance\Ledger;
use AdzerCMS\Balance\MovementEntry;
use AdzerCMS\Balance\Repository\LedgerEntryRepository;
use AdzerCMS\BankTransfer\BankTransferService;
use AdzerCMS\Core\Account\AccountPolicy;
use AdzerCMS\Core\Account\LoginNames;
use AdzerCMS\Core\Account\Status;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\Browser;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\Queries;
use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Core\Ui\Table;
use AdzerCMS\Payments\Entity\Payment;
use AdzerCMS\Payments\PaymentStatus;
use AdzerCMS\Payments\Repository\PaymentRepository;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\DomCrawler\Crawler;

use function Symfony\Component\Clock\now;

final class BalanceWebTest extends SchemaTestCase
{
    use Accounts;
    use Balances;
    use Browser;
    use Configuration;
    use Queries;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = $this->record('79990000010', 'buyer@example.org');
    }

    #[Group('ACMS-BILL-0094')]
    #[Group('ACMS-BAL-0008')]
    #[Group('ACMS-UI-0198')]
    #[Group('ACMS-US-0002')]
    #[Group('ACMS-US-0081')]
    public function testUserSignsInWithTheAccountNumberAndSeesTheBalanceEverywhere(): void
    {
        $this->fund($this->user, '120');

        $this->signIn('u000001', self::PASSWORD);

        self::assertResponseRedirects('/cabinet');
        $home = $this->client->followRedirect();
        $shown = $home->filter('a.balance-display[data-live]');
        self::assertStringContainsString('120', $shown->text());
        self::assertSame('/payment', $shown->attr('href'), 'the balance of the header leads to its section');
        self::assertSame(self::rubles('120'), self::tile($home, self::phrase('balance.title')), 'a narrow screen has the balance on the first page');

        $page = $this->client->request('GET', '/payment');
        self::assertSame(self::rubles('120'), self::tile($page, self::phrase('balance.title')));
        self::assertSame(array_map(self::phrase(...), ['balance.tab.top_up', 'balance.tab.history']), $page->filter('nav.tabs .tab')->each(static fn (Crawler $tab): string => trim($tab->text())));
        self::assertSame(self::phrase('balance.top_up.unavailable'), trim($page->filter('nav.tabs ~ p.muted')->text()), 'without acquiring the page says so');
        self::assertCount(0, $page->filter('form.pay'));
    }

    #[Group('ACMS-FLOW-0006')]
    #[Group('ACMS-BILL-0103')]
    #[Group('ACMS-US-0081')]
    public function testUserTopsUpTheBalanceAndFindsThePaymentInTheHistory(): void
    {
        $this->acquire();
        $this->configure([BalanceSettings::PRESETS => '500, 1000']);
        $this->client->loginUser($this->user);

        $page = $this->client->request('GET', '/payment');
        self::assertSame(['500', '1000'], $page->filter('.amounts button')->each(static fn (Crawler $preset): ?string => $preset->attr('data-amount')));
        self::assertSame('500', $page->filter('.pay input[name="amount"]')->attr('value'));
        self::assertNull($page->filter('.pay button[name="method"]')->attr('disabled'));

        $this->client->submit($page->filter('.pay button[name="method"]')->form(), ['amount' => '700']);
        $payment = self::service(PaymentRepository::class)->findOneBy(['payer' => 'u000001']) ?? self::fail('the order is not made');
        self::assertResponseRedirects('/payment/'.$payment->getNumber());
        self::assertSame([[self::phrase('balance.kind.payment'), self::phrase(PaymentStatus::Pending->label())]], $this->rows('/payment?tab=history'), 'an unpaid order is a row with its state');

        self::confirm($payment, 'OP-7731');

        self::assertSame([[self::phrase('balance.kind.payment'), self::phrase('core.state.done')]], $this->rows('/payment?tab=history&q=op-7731'), 'the search finds the payment by the operation of the provider');
        $card = $this->client->request('GET', (string) $this->client->getCrawler()->filter('#rows tr[data-record]')->attr('data-record'));
        self::assertSame($payment->getNumber(), self::tile($card, self::phrase('balance.operation.order')));
        self::assertSame('OP-7731', self::tile($card, self::phrase('balance.operation.provider_id')));
        self::assertCount(0, $card->filter('button[type="submit"]'), 'the user changes no operation');
    }

    #[Group('ACMS-BAL-0021')]
    #[Group('ACMS-FLOW-0006')]
    #[Group('ACMS-US-0081')]
    public function testUserReturnsToTheAwaitingPaymentAndCancelsOnlyOwn(): void
    {
        $this->acquire();
        $own = $this->topUp($this->user, '700');
        $foreign = $this->topUp($this->record('79990000012', 'other@example.org'), '900');
        $this->client->loginUser($this->user);

        $page = $this->client->request('GET', '/payment');
        self::assertSame(['/payment/'.$own->getNumber()], $page->filter('#live-awaiting a')->each(static fn (Crawler $link): ?string => $link->attr('href')));

        $this->post('/payment/'.$foreign->getNumber().'/cancel');
        self::assertSame(PaymentStatus::Pending, $this->reread($foreign)->getStatus());

        $this->post((string) $page->filter('#live-awaiting form')->attr('action'));
        self::assertResponseRedirects('/payment');
        self::assertSame(PaymentStatus::Cancelled, $this->reread($own)->getStatus());
        self::assertCount(0, $this->client->request('GET', '/payment')->filter('#live-awaiting a'));
    }

    #[Group('ACMS-BILL-0109')]
    #[Group('ACMS-UI-0029')]
    #[Group('ACMS-US-0081')]
    public function testTopUpWithoutAContactLeadsToTheProfile(): void
    {
        $this->acquire();
        $this->user->setPhone(null)->setEmail(null);
        $this->em->flush();
        $this->client->loginUser($this->user);

        $blocked = $this->client->request('GET', '/payment');
        self::assertCount(1, $blocked->filter('.pay .flash-error a[href="/profile?tab=contacts"]'));
        self::assertNotNull($blocked->filter('.pay button[name="method"]')->attr('disabled'));
        $this->post('/payment', ['amount' => '700', 'method' => BankTransferService::METHOD]);
        self::assertSame(self::phrase('balance.refusal.contactless'), self::toast($this->client->followRedirect(), 'error'));
    }

    #[Group('ACMS-FLOW-0008')]
    #[Group('ACMS-US-0081')]
    public function testHistoryHoldsOnlyOwnOperations(): void
    {
        $stranger = $this->record('79990000011');
        $foreign = self::service(Ledger::class)->record($stranger, EntryKind::Adjustment, '10', 'Foreign');
        self::service(Ledger::class)->record($this->user, EntryKind::Adjustment, '-20', 'Delivery');
        $binding = new Payment([], '0.00', Payment::BINDING, '', '79990000010', null, 'u000001', '', new \DateInterval('P1D'));
        $this->em->persist($binding);
        $this->em->flush();
        $this->client->loginUser($this->user);

        self::assertSame([[self::phrase('balance.kind.adjustment'), self::phrase('core.state.done')]], $this->rows('/payment?tab=history'), 'neither an operation of another user nor a card binding is in the history');
        self::assertSame([], $this->rows('/payment?tab=history&kind=payment'));

        $this->client->request('GET', '/operation/entry/'.$foreign->getId());
        self::assertResponseStatusCodeSame(404);
    }

    #[Group('ACMS-UI-0016')]
    #[Group('ACMS-US-0082')]
    public function testUserListCarriesTheBalanceAndSortsByIt(): void
    {
        $debtor = $this->record('79990000011');
        $this->fund($this->user, '900');
        $this->fund($debtor, '-100');
        $this->admin();
        $ids = [(int) $debtor->getId(), (int) $this->user->getId()];

        foreach (['asc' => $ids, 'desc' => array_reverse($ids)] as $order => $expected) {
            $sorted = $this->fragment('/admin/users?sort=balance&order='.$order)->filter('tbody tr[data-href]')->each(static fn (Crawler $row): int => (int) basename((string) $row->attr('data-href')));
            self::assertSame($expected, array_values(array_intersect($sorted, $ids)), $order);
        }

        $list = $this->client->request('GET', '/admin/users');
        self::assertCount(1, self::cell($list, self::service(LoginNames::class)->of($debtor), self::phrase('balance.title'))->filter('.minus'), 'a debt is marked');

        $this->assertListingKeepsItsQueries('/admin/users', function (int $from, int $to): void {
            foreach (range($from, $to) as $number) {
                $this->record(\sprintf('7999100%04d', $number));
            }
        });
    }

    #[Group('ACMS-BAL-0011')]
    #[Group('ACMS-BILL-0049')]
    #[Group('ACMS-UI-0027')]
    #[Group('ACMS-US-0082')]
    public function testAdministratorChangesTheBalanceByOneDialog(): void
    {
        $this->admin();
        $page = \sprintf('/admin/users/%d?tab=balance', $this->user->getId());
        $url = \sprintf('/admin/users/%d/entry', $this->user->getId());
        self::assertCount(1, $this->client->request('GET', $page)->filter(\sprintf('.section-head [hx-get="%s"]', $url)));

        $dialog = $this->client->request('GET', $url);
        self::assertSame(['payment', 'adjustment'], $dialog->filter('[name="kind"] option')->each(static fn (Crawler $option): ?string => $option->attr('value')));
        self::assertSame(['kind=payment|adjustment', 'kind=payment|adjustment'], $dialog->filter('[data-when]')->each(static fn (Crawler $field): ?string => $field->attr('data-when')));

        $moment = now()->modify('-3 days')->setTime(14, 30)->format(MovementEntry::MOMENT);
        $entry = ['kind' => 'payment', 'amount' => '2000', 'comment' => 'Cash', 'at' => $moment];
        foreach ([
            'balance.refusal.amount' => ['amount' => '0'],
            'balance.refusal.kind' => ['kind' => 'carryover'],
            'balance.refusal.entry' => ['comment' => ''],
        ] as $reason => $fields) {
            $this->post($url, $fields + $entry);
            self::assertSame(self::phrase($reason), self::toast($this->client->followRedirect(), 'error'));
        }
        self::assertSame('0.00', $this->account($this->user)->getBalance());

        $this->post($url, $entry);
        $this->post($url, $entry);
        self::assertResponseRedirects($page);
        $account = $this->account($this->user);
        self::assertSame(['2000.00', $moment], [$account->getBalance(), $account->getLastPaymentAt()?->format(MovementEntry::MOMENT)], 'a repeat of the same action makes no second operation');
        self::assertSame([[self::phrase('balance.kind.payment'), self::phrase('core.state.done')]], $this->rows($page));
        self::assertSame(self::phrase('core.moment.day', ['at' => $account->getLastPaymentAt()]), self::tile($this->client->getCrawler(), self::phrase('balance.last_payment')));
    }

    #[Group('ACMS-BILL-0049')]
    #[Group('ACMS-BILL-0170')]
    #[Group('ACMS-FLOW-0008')]
    #[Group('ACMS-US-0082')]
    public function testAdministratorReworksOwnOperationAndRevokesTheTransferFromTheirCards(): void
    {
        $this->acquire();
        $ledger = self::service(Ledger::class);
        $manual = $ledger->operator($this->user, EntryKind::Adjustment, '50', 'Gift', now());
        $module = $ledger->record($this->user, EntryKind::Adjustment, '-7', 'Delivery');
        $payment = $this->topUp($this->user, '300');
        self::confirm($payment, 'op-1');
        $credit = self::service(LedgerEntryRepository::class)->findOneBy(['payment' => $payment]) ?? self::fail('the payment has no movement');
        $this->admin();

        $finance = $this->client->request('GET', '/admin/finance');
        self::assertCount(3, $finance->filter('#rows tr[data-record]'));
        self::assertCount(3, $finance->filter(\sprintf('#rows a[href="/admin/users/%d"]', $this->user->getId())), 'the operations of all users name the user');

        $amend = '/admin/finance/entry/'.$manual->getId();
        self::assertSame($amend, $this->client->request('GET', '/operation/entry/'.$manual->getId())->filter('form.modal-body')->attr('action'));
        $this->post($amend, ['amount' => 'text', 'at' => now()->format(MovementEntry::MOMENT), 'description' => 'Gift']);
        self::assertSame(self::phrase('balance.refusal.amend'), self::toast($this->client->followRedirect(), 'error'));
        $this->post($amend, ['amount' => '25', 'at' => now()->format(MovementEntry::MOMENT), 'description' => 'Smaller gift']);
        self::assertResponseRedirects('/admin/finance?tab=operations');
        self::assertSame(['318.00', 'Smaller gift'], [$this->account($this->user)->getBalance(), $this->reread($manual)->getDescription()]);
        $this->post($amend, ['drop' => '1']);
        self::assertSame('293.00', $this->account($this->user)->getBalance());

        $this->post('/admin/finance/entry/'.$module->getId(), ['drop' => '1']);
        self::assertSame(self::phrase('balance.refusal.automatic'), self::toast($this->client->followRedirect(), 'error'));

        $revoke = \sprintf('/admin/finance/entry/%d/revoke', $credit->getId());
        self::assertSame($revoke, $this->client->request('GET', '/operation/entry/'.$credit->getId())->filter('form.modal-body')->attr('action'));
        $this->post($revoke);
        self::assertSame('-7.00', $this->account($this->user)->getBalance());
    }

    #[Group('ACMS-BAL-0007')]
    #[Group('ACMS-US-0003')]
    #[Group('ACMS-US-0081')]
    public function testRecordWithMoneyOrOperationsIsNotRemoved(): void
    {
        $this->acquire();
        $policy = self::service(AccountPolicy::class, 'AdzerCMS\Balance\BalancePolicy');
        self::assertNull($policy->deletionRefusal($this->user));
        $idle = $this->record('79990000011');
        $this->topUp($idle, '100');
        $number = self::service(BalanceAccounts::class)->number($idle);
        $this->admin();

        $this->post(\sprintf('/admin/users/%d/drop', $idle->getId()));
        self::assertResponseRedirects('/admin/users');
        self::assertNull(self::service(BalanceAccounts::class)->findByNumber($number));
        self::assertSame([], self::service(PaymentRepository::class)->findBy(['payer' => $number]), 'an unpaid order goes with the record');

        $this->fund($this->user, '-5');
        self::assertSame(self::phrase('balance.refusal.has_debt'), self::reason($policy->deletionRefusal($this->user)));
        $this->fund($this->user, '15');
        self::assertSame(self::phrase('balance.refusal.has_balance'), self::reason($policy->deletionRefusal($this->user)));

        $this->post(\sprintf('/admin/users/%d/drop', $this->user->getId()));
        self::assertSame(self::phrase('balance.refusal.archive_only'), self::toast($this->client->followRedirect(), 'error'));
        $this->post(\sprintf('/admin/users/%d/state', $this->user->getId()), ['status' => Status::Archived->value]);
        self::assertSame(Status::Archived, $this->reread($this->user)->getStatus());
    }

    #[Group('ACMS-BAL-0023')]
    #[Group('ACMS-UI-0009')]
    #[Group('ACMS-US-0082')]
    public function testLongListIsSplitIntoPages(): void
    {
        $this->acquire();
        $this->topUp($this->user, '300');
        foreach (range(1, Table::SIZE) as $number) {
            self::service(Ledger::class)->record($this->user, EntryKind::Adjustment, '1', 'Operation '.$number);
        }
        $this->admin();
        $states = fn (string $address): array => array_unique($this->client->request('GET', $address)->filter('#rows tr[data-record]')->each(static fn (Crawler $row): string => trim($row->filter('td')->last()->text())));

        self::assertSame([self::phrase('core.state.done')], $states('/admin/finance'));
        self::assertCount(Table::SIZE, $this->client->getCrawler()->filter('#rows tr[data-record]'));
        self::assertSame([self::phrase(PaymentStatus::Pending->label())], $states('/admin/finance?page=2'), 'the unpaid order, older than the entries, ends the list of both');
        self::assertCount(1, $this->client->getCrawler()->filter('#rows tr[data-record]'));
        self::assertSame([self::phrase(PaymentStatus::Pending->label())], $states('/admin/finance?sort=status&order=desc&status=pending'));
    }

    #[Group('ACMS-UI-0261')]
    #[Group('ACMS-US-0003')]
    #[Group('ACMS-US-0066')]
    public function testPagesOfMoneyAreMenuItemsWithOneRowOfTabsAtMost(): void
    {
        $this->acquire();
        $this->topUp($this->user, '300');
        $this->admin();
        $finance = self::phrase('balance.menu.finance');
        $transfers = self::phrase('bank_transfer.menu');
        $texts = static fn (Crawler $nodes): array => $nodes->each(static fn (Crawler $node): string => trim($node->text()));

        foreach (['/admin/finance' => [$finance, $finance], '/admin/transfers' => [$transfers, $transfers.' 1']] as $address => [$heading, $item]) {
            $page = $this->client->request('GET', $address);

            self::assertSame([$heading], $texts($page->filter('.card-head h1')));
            self::assertSame([$item], $texts($page->filter('.nav-section-admin .nav-item.active')), 'the item holds the number of the waiting ones');
            self::assertLessThan(2, $page->filter('nav.tabs')->count());
        }
    }

    /** @return list<array{string, string}> */
    private function rows(string $url): array
    {
        $listing = $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();

        return $listing->filter('#rows tr[data-record]')->each(static fn (Crawler $row): array => [
            trim($row->filter('td')->eq(2)->text()),
            trim($row->filter('td')->last()->text()),
        ]);
    }

    private static function rubles(string $amount): string
    {
        return self::phrase(Money::rubles($amount));
    }
}

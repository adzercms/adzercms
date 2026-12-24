<?php

declare(strict_types=1);

namespace AdzerCMS\Invoices\Tests;

use AdzerCMS\Contracts\Ui\Area;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Notice\Notifier;
use AdzerCMS\Core\Setting\Language;
use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\Delivery;
use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Core\Ui\Period;
use AdzerCMS\Core\Ui\PeriodScale;
use AdzerCMS\Invoices\BankInflow;
use AdzerCMS\Invoices\Documents;
use AdzerCMS\Invoices\Entity\Inflow;
use AdzerCMS\Invoices\Entity\Invoice;
use AdzerCMS\Invoices\InflowDigest;
use AdzerCMS\Invoices\InvoiceContent;
use AdzerCMS\Invoices\Invoices;
use AdzerCMS\Invoices\InvoiceSeries;
use AdzerCMS\Invoices\InvoiceSettings;
use AdzerCMS\Invoices\InvoiceStatus;
use AdzerCMS\Invoices\Repository\InflowRepository;
use AdzerCMS\Invoices\Repository\InvoiceRepository;
use AdzerCMS\Organizations\Entity\Organization;
use AdzerCMS\Organizations\Organizations;
use AdzerCMS\Organizations\Repository\OrganizationRepository;
use AdzerCMS\Support\DigestLine;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

final class InvoiceTest extends SchemaTestCase
{
    use Accounts;
    use Configuration;
    use Delivery;

    private User $user;
    private Organization $payer;
    private Organization $seller;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = $this->record('79990000010', 'buyer@example.org');
        $this->payer = $this->organization($this->user, 'Payer LLC', '7712345678');
        $this->seller = $this->organization(null, 'Operator LLC', '7701234567');
        $this->seller->getRequisites()
            ->setKpp('770101001')
            ->setBankName('Village bank')
            ->setBankBik('044525225')
            ->setBankAccount('40702810000000000001')
            ->setBankCorrespondent('30101810400000000225')
            ->setDirector('Ivanov Ivan Petrovich');
        $this->em->flush();
    }

    #[Group('ACMS-INV-0006')]
    #[Group('ACMS-INV-0008')]
    #[Group('ACMS-INV-0009')]
    #[Group('ACMS-US-0006')]
    public function testIssuedInvoiceCarriesNumberPurposeAndDueDate(): void
    {
        $this->configure([InvoiceSettings::DUE_DAYS => '14']);
        $invoices = self::service(Invoices::class);

        $invoice = $invoices->issue($this->user, $this->payer, $this->seller, '2400', new \DateTimeImmutable('2026-03-10 15:40'));

        self::assertSame('2026-00001', $invoice->getNumber());
        self::assertSame(InvoiceStatus::Pending, $invoice->getStatus());
        self::assertSame('2400.00', $invoice->getAmount());
        self::assertSame('2026-03-10', $invoice->getIssuedAt()->format('Y-m-d'));
        self::assertSame('2026-03-24', $invoice->getDueAt()->format('Y-m-d'), 'the term of payment is the setting of the module');
        self::assertSame(self::phrase('invoices.purpose', ['inn' => '7712345678']), $invoice->getPurpose(), 'without a keeper of the instance the purpose names the payer');
        self::assertNull($invoice->getActNumber());

        self::assertSame('2026-00002', $invoices->issue($this->user, $this->payer, $this->seller, '100', new \DateTimeImmutable('2026-12-31'))->getNumber(), 'the number goes next within the year');
        self::assertSame('2027-00001', $invoices->issue($this->user, $this->payer, $this->seller, '100', new \DateTimeImmutable('2027-01-02'))->getNumber(), 'a new year counts anew');
    }

    #[Group('ACMS-INV-0058')]
    public function testSimultaneousIssueWaitsForTheNumberOfTheFirst(): void
    {
        $params = $this->em->getConnection()->getParams();
        [$first, $second] = [DriverManager::getConnection($params), DriverManager::getConnection($params)];
        $second->executeStatement($second->getDatabasePlatform() instanceof PostgreSQLPlatform ? "SET lock_timeout = '1s'" : 'SET SESSION innodb_lock_wait_timeout = 1');
        $prefix = Invoices::prefix(false, new \DateTimeImmutable('2026-03-10'));

        $first->beginTransaction();
        self::assertSame(4, (new InvoiceSeries($first))->next($prefix, 3), 'the series goes on from the issued invoices');
        self::assertSame(5, (new InvoiceSeries($first))->next($prefix, 3), 'the number of a removed invoice is not given again');

        $second->beginTransaction();
        try {
            (new InvoiceSeries($second))->next($prefix, 3);
            self::fail('the number is given while the transaction of the first one is open');
        } catch (DriverException) {
            $second->rollBack();
        }

        $first->rollBack();
        $second->beginTransaction();
        self::assertSame(4, (new InvoiceSeries($second))->next($prefix, 3), 'a rolled back issue leaves no gap');
        $second->rollBack();
    }

    #[Group('ACMS-INV-0007')]
    #[Group('ACMS-INV-0008')]
    #[Group('ACMS-US-0006')]
    public function testTaxIsTakenOutOfTheAmountAndKeptByTheInvoice(): void
    {
        $this->configure([InvoiceSettings::VAT_PERCENT => '22']);
        $invoices = self::service(Invoices::class);

        $taxed = $invoices->issue($this->user, $this->payer, $this->seller, '12200');

        self::assertSame(22, $taxed->getVatPercent());
        self::assertSame('2200.00', $taxed->getVat());
        self::assertSame('10000.00', $taxed->getNet());
        self::assertSame('12200.00', $taxed->getAmount(), 'the tax does not raise the amount of the invoice');

        $this->configure([InvoiceSettings::VAT_PERCENT => '5']);
        self::assertSame('1428.57', $invoices->issue($this->user, $this->payer, $this->seller, '30000')->getVat(), 'the tax is rounded to the nearest kopeck');

        $this->configure([InvoiceSettings::VAT_PERCENT => '0']);
        $free = $invoices->issue($this->user, $this->payer, $this->seller, '500');

        self::assertSame(22, $taxed->getVatPercent(), 'the issued invoice keeps its rate');
        self::assertSame('0.00', $free->getVat());
        self::assertSame(self::phrase('invoices.document.no_vat'), self::service(Documents::class)->invoice($free)['vat']);
    }

    #[Group('ACMS-INV-0009')]
    #[Group('ACMS-INV-0014')]
    #[Group('ACMS-US-0007')]
    public function testPaymentGivesActInOrderOfPaymentOnce(): void
    {
        $invoices = self::service(Invoices::class);
        $first = $invoices->issue($this->user, $this->payer, $this->seller, '1500', new \DateTimeImmutable('2026-03-02'));
        $second = $invoices->issue($this->user, $this->payer, $this->seller, '700', new \DateTimeImmutable('2026-03-03'));

        self::assertNull($invoices->pay($second, new \DateTimeImmutable('2026-03-12 18:30')));
        self::assertNull($invoices->pay($first, new \DateTimeImmutable('2026-03-13')));

        self::assertSame(InvoiceStatus::Paid, $second->getStatus());
        self::assertSame(Invoices::ACT_PREFIX.'2026-00001', $second->getActNumber(), 'the act takes the number by the order of payment');
        self::assertSame(Invoices::ACT_PREFIX.'2026-00002', $first->getActNumber());
        self::assertSame('2026-03-12', $second->getPaidAt()?->format('Y-m-d'), 'the act is dated by the day of payment');

        $repeat = $invoices->pay($second, new \DateTimeImmutable('2026-03-20'));

        self::assertNotNull($repeat);
        self::assertSame(self::phrase('invoices.refusal.paid'), self::phrase($repeat->reason));
        self::assertSame(Invoices::ACT_PREFIX.'2026-00001', $second->getActNumber(), 'the repeat changes nothing');
        self::assertSame('2026-03-12', $second->getPaidAt()->format('Y-m-d'));
    }

    #[Group('ACMS-INV-0014')]
    #[Group('ACMS-US-0007')]
    public function testCancelledInvoiceIsPaidByMoneyThatCame(): void
    {
        $invoices = self::service(Invoices::class);
        $invoice = $invoices->issue($this->user, $this->payer, $this->seller, '700', new \DateTimeImmutable('2026-03-01'));

        self::assertSame([$invoice->getNumber()], $invoices->cancelOverdue(new \DateTimeImmutable('2026-03-20')));
        self::assertSame(InvoiceStatus::Cancelled, $invoice->getStatus());

        self::assertNull($invoices->pay($invoice, new \DateTimeImmutable('2026-03-21')), 'money came after the cancellation: the invoice is paid');
        self::assertSame(InvoiceStatus::Paid, $invoice->getStatus());
        self::assertNotNull($invoice->getActNumber());
    }

    #[Group('ACMS-INV-0015')]
    #[Group('ACMS-INV-0016')]
    #[Group('ACMS-US-0006')]
    public function testOnlyPendingInvoiceIsCancelledAndOverdueGoesByTheRun(): void
    {
        $invoices = self::service(Invoices::class);
        $stale = $invoices->issue($this->user, $this->payer, $this->seller, '700', new \DateTimeImmutable('2026-03-01'));
        $fresh = $invoices->issue($this->user, $this->payer, $this->seller, '800', new \DateTimeImmutable('2026-03-20'));
        $paid = $invoices->issue($this->user, $this->payer, $this->seller, '900', new \DateTimeImmutable('2026-03-01'));
        $invoices->pay($paid, new \DateTimeImmutable('2026-03-02'));
        self::mockTime('2026-03-20');
        $run = self::command('adzercms:invoices');

        self::assertSame(Command::SUCCESS, $run->execute([]));
        self::assertSame('cancelled past the term: '.$stale->getNumber(), trim($run->getDisplay()));
        self::assertSame(InvoiceStatus::Cancelled, $stale->getStatus());
        self::assertSame(InvoiceStatus::Pending, $fresh->getStatus());
        self::assertSame(InvoiceStatus::Paid, $paid->getStatus(), 'the run leaves the paid one');

        foreach ([$stale, $paid] as $settled) {
            $refusal = $invoices->cancel($settled);
            self::assertNotNull($refusal);
            self::assertSame(self::phrase('invoices.refusal.settled'), self::phrase($refusal->reason));
        }
        self::assertSame(InvoiceStatus::Paid, $paid->getStatus());

        self::assertNull($invoices->cancel($fresh));
        self::assertSame(InvoiceStatus::Cancelled, $fresh->getStatus());

        $raced = $invoices->issue($this->user, $this->payer, $this->seller, '600', new \DateTimeImmutable('2026-03-20'));
        $this->em->getConnection()->update('invoice', ['status' => InvoiceStatus::Paid->value], ['id' => $raced->getId()]);
        self::assertNotNull($invoices->cancel($raced), 'the payment that came after the invoice was read stands');
        self::assertSame(InvoiceStatus::Paid, $raced->getStatus());
    }

    #[Group('ACMS-INV-0013')]
    #[Group('ACMS-US-0006')]
    public function testKeeperNamesPurposeAndCreditsPaymentInsideItsTransaction(): void
    {
        $connection = $this->em->getConnection();
        $keeper = new KeeperFixture($connection);
        $invoices = $this->kept($keeper);
        $invoice = $invoices->issue($this->user, $this->payer, $this->seller, '1500', new \DateTimeImmutable('2026-03-02'), 'Site support');

        self::assertSame([false, 'Top-up of account '.$this->user->getId()], [$invoices->asksPurpose(), $invoice->getPurpose()], 'the keeper names the purpose at issue');

        $outer = $connection->getTransactionNestingLevel();
        self::assertNull($invoices->pay($invoice, new \DateTimeImmutable('2026-03-05')));
        self::assertSame([['credit', true, $outer + 1], ['credited', true, $outer]], $keeper->calls, 'crediting goes inside the transaction of payment, work beyond the database after its commit');

        $failing = $invoices->issue($this->user, $this->payer, $this->seller, '700', new \DateTimeImmutable('2026-03-06'));
        $keeper->calls = [];
        $keeper->refuses = true;

        try {
            $invoices->pay($failing, new \DateTimeImmutable('2026-03-07'));
            self::fail('the failure of crediting reaches the caller');
        } catch (\RuntimeException $failure) {
            self::assertSame('Crediting failed', $failure->getMessage());
        }

        self::assertSame([['credit', true, $outer + 1]], $keeper->calls, 'a failed crediting is not announced as credited');
        self::assertSame(
            ['status' => InvoiceStatus::Pending->value, 'act_number' => null],
            $connection->fetchAssociative('SELECT status, act_number FROM invoice WHERE id = ?', [$failing->getId()]),
            'the failure of crediting rolls the payment back',
        );
    }

    #[Group('ACMS-INV-0052')]
    #[Group('ACMS-INV-0053')]
    #[Group('ACMS-INV-0054')]
    #[Group('ACMS-INV-0055')]
    #[Group('ACMS-INV-0056')]
    #[Group('ACMS-INV-0057')]
    public function testInvoiceOfASubjectListsItsItemsAndGoesByItsModulePastTheKeeper(): void
    {
        $this->configure(self::MAIL + [InvoiceSettings::DUE_DAYS => '5']);
        self::mockTime('2026-03-02 12:00');
        $connection = $this->em->getConnection();
        [$keeper, $subject] = [new KeeperFixture($connection), new SubjectFixture($connection)];
        $invoices = $this->kept($keeper, $subject);
        $bill = fn (bool $acted): Invoice => $invoices->bill($subject, new InvoiceContent('Order 7', [
            ['name' => 'Mug', 'quantity' => 2, 'price' => '450.50'],
            ['name' => 'Delivery', 'quantity' => 1, 'price' => '300'],
        ], $acted), $this->user, $this->payer, $this->seller);
        $outer = $connection->getTransactionNestingLevel();

        $goods = $bill(false);
        self::assertSame(['1201.00', 'Order 7'], [$goods->getAmount(), $goods->getPurpose()]);
        self::assertCount(0, self::getMailerMessages(), 'the module sends the letter after its own transaction');
        $invoices->send($goods);
        self::assertCount(1, $this->letter()->getAttachments());
        $rows = new Crawler(self::service(Environment::class)->render(Documents::INVOICE, self::service(Documents::class)->invoice($goods)))
            ->filter('.doc-table tbody tr')->each(static fn (Crawler $row): array => $row->filter('td')->each(static fn (Crawler $cell): string => str_replace("\u{a0}", ' ', trim($cell->text()))));
        $piece = self::phrase('invoices.document.piece');
        self::assertSame([['1', 'Mug', '2', $piece, '450,50', '901,00'], ['2', 'Delivery', '1', $piece, '300,00', '300,00']], $rows);

        self::assertNull($invoices->pay($goods));
        self::assertSame([['credit', 'paid', $outer + 1], ['credited', 'paid', $outer]], $subject->calls);
        self::assertNull($goods->getActNumber(), 'the module gives no act');
        self::assertCount(0, $this->letter()->getAttachments());
        $service = $bill(true);
        self::assertNull($invoices->pay($service));
        self::assertSame(Invoices::ACT_PREFIX.'2026-00001', $service->getActNumber());

        self::assertSame([], $keeper->calls);
        self::assertSame(Money::normalize('0'), $invoices->suggested($this->user), 'a paid order is no amount of the next invoice');

        $subject->calls = [];
        [$withdrawn, $overdue] = [$bill(true), $bill(true)];
        self::assertNull($invoices->remind($this->user, new \DateTimeImmutable('2026-03-03'), new \DateTimeImmutable('2026-03-10')), 'an invoice of an order is not reminded');
        self::assertNull($invoices->cancel($withdrawn));
        self::assertSame([$overdue->getNumber()], $invoices->cancelOverdue(new \DateTimeImmutable('2026-03-08')));
        $cancelled = [['cancel', 'cancelled', $outer + 1], ['cancelled', 'cancelled', $outer]];
        self::assertSame([...$cancelled, ...$cancelled], $subject->calls);

        $subject->calls = [];
        $dropped = $bill(true);
        self::assertSame([true, false, InvoiceStatus::Cancelled, []], [$invoices->withdraw($dropped), $invoices->withdraw($dropped), $dropped->getStatus(), $subject->calls], 'the module that withdraws its invoice is not called back');

        $topUp = $invoices->issue($this->user, $this->payer, $this->seller, '100');
        self::assertSame([(int) $goods->getId() => 'Order 7'], array_map(static fn (array $link): string => self::phrase($link['label']), $invoices->links([$goods, $topUp], Area::Cabinet)));

        $refusal = $this->kept($keeper)->pay($withdrawn);
        self::assertSame(self::phrase('invoices.refusal.subject'), self::phrase($refusal->reason ?? self::fail('the module of the invoice is off')));
        self::assertSame(InvoiceStatus::Cancelled, $withdrawn->getStatus());
    }

    #[Group('ACMS-INV-0038')]
    #[Group('ACMS-US-0006')]
    public function testDefaultAmountIsLastPaidThenSuggestionOfKeeperThenZero(): void
    {
        $keeper = new KeeperFixture($this->em->getConnection());
        $invoices = $this->kept($keeper);

        self::assertSame(Money::normalize('0'), $invoices->suggested($this->user), 'without a paid invoice and a suggestion the amount is zero');

        $keeper->suggestion = '3000.00';
        self::assertSame('3000.00', $invoices->suggested($this->user), 'without a paid invoice the keeper suggests');

        $paid = $invoices->issue($this->user, $this->payer, $this->seller, '1500', new \DateTimeImmutable('2026-03-02'));
        self::assertNull($invoices->pay($paid, new \DateTimeImmutable('2026-03-03')));
        self::assertSame('1500.00', $invoices->suggested($this->user), 'the last paid invoice goes before the suggestion');
    }

    #[Group('ACMS-INV-0039')]
    #[Group('ACMS-INV-0048')]
    #[Group('ACMS-US-0006')]
    public function testReminderLettersPendingInvoiceOrIssuesNewOneOncePerDay(): void
    {
        $this->configure(self::MAIL);
        $keeper = new KeeperFixture($this->em->getConnection());
        $invoices = $this->kept($keeper);
        $day = new \DateTimeImmutable('2026-04-10');
        $until = new \DateTimeImmutable('2026-04-17');

        self::assertNull($invoices->remind($this->user, $day, $until), 'a zero amount issues no invoice');

        $keeper->suggestion = '3000.00';
        $issued = $invoices->remind($this->user, $day, $until) ?? self::fail('the reminder issues an invoice');
        self::assertSame('3000.00', $issued->getAmount());
        self::assertSame([$this->payer->getId(), $this->seller->getId()], [$issued->getPayer()?->getId(), $issued->getSeller()?->getId()]);
        self::assertStringContainsString(self::phrase('invoices.mail.issued.until', ['until' => $until]), $this->letterText(), 'the letter names the date of the module');
        $letters = \count(self::getMailerMessages());

        self::assertSame($issued->getId(), $invoices->remind($this->user, $day, $until)?->getId(), 'the pending invoice is reminded, not issued anew');
        self::assertCount($letters, self::getMailerMessages(), 'one letter of the invoice a day');

        self::assertSame($issued->getId(), $invoices->remind($this->user, $day->modify('+1 day'), $until)?->getId());
        self::assertCount($letters + 1, self::getMailerMessages(), 'the next day letters again');

        $stranger = $this->record('79990000011', 'stranger@example.org');
        self::assertNull($invoices->remind($stranger, $day, $until), 'without organizations of the user there is no invoice');

        $keeper->reminds = false;
        self::assertNull($invoices->remind($this->user, $day->modify('+2 days'), $until), 'organizations the module keeps out of reminders get no letter');
        self::assertCount($letters + 1, self::getMailerMessages());
    }

    #[Group('ACMS-INV-0025')]
    #[Group('ACMS-US-0006')]
    public function testStatementTakesIssuedAndPaidWithoutCancelled(): void
    {
        $invoices = self::service(Invoices::class);
        $records = self::service(InvoiceRepository::class);
        $before = $invoices->issue($this->user, $this->payer, $this->seller, '1000', new \DateTimeImmutable('2026-02-10'));
        $settled = $invoices->issue($this->user, $this->payer, $this->seller, '400', new \DateTimeImmutable('2026-02-11'));
        $invoices->pay($settled, new \DateTimeImmutable('2026-02-12'));
        $inside = $invoices->issue($this->user, $this->payer, $this->seller, '2000', new \DateTimeImmutable('2026-03-05'));
        $invoices->pay($inside, new \DateTimeImmutable('2026-03-06'));
        $invoices->cancel($invoices->issue($this->user, $this->payer, $this->seller, '900', new \DateTimeImmutable('2026-03-07')));
        $invoices->pay($before, new \DateTimeImmutable('2026-04-01'));
        $other = $this->organization($this->user, 'Second payer LLC', '7712345600');
        $invoices->issue($this->user, $other, $this->seller, '300', new \DateTimeImmutable('2026-03-08'));

        $period = new Period(PeriodScale::Month, 2026, 3);
        $rows = $records->statement($this->payer, $period->since(), $period->until());

        self::assertSame(
            [['2026-03-05', '2000.00', '0.00'], ['2026-03-06', '0.00', '2000.00']],
            array_map(static fn (array $row): array => [$row['date']->format('Y-m-d'), $row['debit'], $row['credit']], $rows),
            'the debit goes by the day of issue, the credit by the day of payment, the cancelled one and other payers stay out',
        );
        self::assertSame('1000.00', $records->opening($this->payer, $period->since()), 'the opening balance is the same difference before the period');
    }

    #[Group('ACMS-INV-0006')]
    #[Group('ACMS-CORE-0114')]
    #[Group('ACMS-US-0006')]
    public function testInvoiceKeepsRequisitesOfTheMomentOfIssue(): void
    {
        $id = self::service(Invoices::class)->issue($this->user, $this->payer, $this->seller, '300')->getId();

        $this->payer->getRequisites()->setName('Renamed LLC');
        $this->seller->getRequisites()->setBankAccount('40702810000000000099');
        $this->em->flush();
        $this->em->clear();

        $kept = self::service(InvoiceRepository::class)->find($id) ?? self::fail('the invoice does not exist');
        self::assertSame('Payer LLC', $kept->getPayerRequisites()->getName());
        self::assertSame('40702810000000000001', $kept->getSellerRequisites()->getBankAccount());
        self::assertSame('Renamed LLC', $kept->getPayer()?->getRequisites()->getName(), 'the link leads to the card itself');
    }

    #[Group('ACMS-INV-0017')]
    #[Group('ACMS-INV-0021')]
    #[Group('ACMS-INV-0022')]
    #[Group('ACMS-INV-0023')]
    #[Group('ACMS-US-0006')]
    public function testDocumentsAreBuiltAsFiles(): void
    {
        self::service(LocaleSwitcher::class)->setLocale('ru');
        $invoices = self::service(Invoices::class);
        $documents = self::service(Documents::class);
        $invoice = $invoices->issue($this->user, $this->payer, $this->seller, '1234.05');

        $context = $documents->invoice($invoice);

        self::assertSame('Одна тысяча двести тридцать четыре рубля 05 копеек', $context['words'], 'the kopecks go by digits with their word');
        self::assertIsString($context['qr']);
        self::assertStringStartsWith('data:image/svg+xml;base64,', $context['qr']);
        self::assertSame([
            'ST00012',
            'Name=Operator LLC',
            'PersonalAcc=40702810000000000001',
            'BankName=Village bank',
            'BIC=044525225',
            'CorrespAcc=30101810400000000225',
            'PayeeINN=7701234567',
            'KPP=770101001',
            'Sum=123405',
            'Purpose='.self::phrase('invoices.document.payment', ['number' => $invoice->getNumber(), 'purpose' => $invoice->getPurpose()], 'ru'),
        ], explode('|', $documents->payment($invoice)), 'the payment code of the bank standard carries the payee, the amount in kopecks and the invoice the inflow is matched by');
        $fields = explode('|', $documents->payment($invoices->issue($this->user, $this->payer, $this->seller, '100', purpose: str_repeat('Support | ', 25))));
        self::assertSame([10, 210], [\count($fields), mb_strlen(substr($fields[9], \strlen('Purpose=')))], 'the text of the operator keeps the fields of the standard and its limit');
        self::assertSame('Ivanov I. P.', Documents::signer($this->seller->getRequisites()->getDirector()));
        self::assertStringStartsWith('%PDF', $documents->pdf(Documents::INVOICE, $context));

        $invoices->pay($invoice);

        self::assertStringStartsWith('%PDF', $documents->pdf(Documents::ACT, $documents->act($invoice)));
    }

    #[Group('ACMS-INV-0026')]
    #[Group('ACMS-CORE-0119')]
    #[Group('ACMS-US-0006')]
    public function testIssueAndPaymentMailTheirDocument(): void
    {
        $this->configure(self::MAIL);
        $invoices = self::service(Invoices::class);
        $documents = self::service(Documents::class);

        $invoice = $invoices->issue($this->user, $this->payer, $this->seller, '999');

        self::assertCount(1, self::getMailerMessages());
        self::assertSame('buyer@example.org', $this->letter()->getTo()[0]->getAddress());
        self::assertSame(self::phrase('invoices.mail.issued.subject', ['brand' => 'Village network', 'number' => $invoice->getNumber()]), $this->letter()->getSubject());
        $attachments = $this->letter()->getAttachments();
        self::assertCount(1, $attachments);
        self::assertSame($documents->fileName(Documents::INVOICE, $invoice->getNumber()), $attachments[0]->getFilename());
        self::assertSame('application/pdf', $attachments[0]->getMediaType().'/'.$attachments[0]->getMediaSubtype());
        self::assertStringStartsWith('%PDF', $attachments[0]->getBody());

        $invoices->pay($invoice);

        self::assertCount(2, self::getMailerMessages());
        self::assertSame(self::phrase('invoices.mail.paid.subject', ['brand' => 'Village network', 'number' => $invoice->getNumber()]), $this->letter()->getSubject());
        self::assertSame($documents->fileName(Documents::ACT, (string) $invoice->getActNumber()), $this->letter()->getAttachments()[0]->getFilename(), 'the paid invoice brings its act');

        $bare = $this->record('79990000011');
        $invoices->issue($bare, $this->organization($bare, 'Bare LLC', '7712345611'), $this->seller, '100');

        self::assertCount(2, self::getMailerMessages(), 'a record without email gets no letter');
    }

    #[Group('ACMS-INV-0026')]
    #[Group('ACMS-US-0006')]
    public function testDocumentOfTheLetterSpeaksTheLanguageOfTheAddressee(): void
    {
        $this->configure(self::MAIL);
        $this->user->setLanguage('ru');

        $invoice = self::service(Invoices::class)->issue($this->user, $this->payer, $this->seller, '999');

        self::assertSame('Счёт '.$invoice->getNumber().'.pdf', $this->letter()->getAttachments()[0]->getFilename());
    }

    #[Group('ACMS-INV-0005')]
    #[Group('ACMS-US-0006')]
    public function testOrganizationWithDocumentsIsNotRemoved(): void
    {
        self::service(Invoices::class)->issue($this->user, $this->payer, $this->seller, '100');
        $idle = $this->organization($this->user, 'Idle LLC', '7712345622');
        $organizations = self::service(Organizations::class);

        foreach ([$this->payer, $this->seller] as $side) {
            $refusal = $organizations->remove($side);
            self::assertNotNull($refusal);
            self::assertSame(self::phrase('invoices.refusal.documents'), self::phrase($refusal->reason));
        }

        $id = $idle->getId();
        self::assertNull($organizations->remove($idle));
        self::assertNull(self::service(OrganizationRepository::class)->find($id));
        self::assertCount(2, self::service(OrganizationRepository::class)->findAll(), 'the sides of the invoice stay');
    }

    #[Group('ACMS-SUP-0012')]
    #[Group('ACMS-INV-0030')]
    #[Group('ACMS-US-0007')]
    public function testDigestNamesInflowsWaitingForTheOperator(): void
    {
        $later = $this->inflow('later', '2026-09-23', '700.00', '7712345678', null, 'For invoice 2026-00002');
        $earlier = $this->inflow('earlier', '2026-09-22', '1500.00', '7712345678', 'Payer LLC', 'For invoice 2026-00001');
        $anonymous = $this->inflow('anonymous', '2026-09-24', '300.00', null, null, 'Gift');
        $this->inflow('resolved', '2026-09-21', '900.00', null, 'Other LLC', 'Rent')->resolve();
        $this->em->flush();

        $digest = new InflowDigest(self::service(InflowRepository::class), self::service(UrlGeneratorInterface::class));
        $line = static fn (Inflow $inflow, string $text): array => [$text, 'http://localhost/admin/bank?record='.$inflow->getId()];

        self::assertSame([
            $line($earlier, "поступление 22.09.2026, 1\u{a0}500\u{a0}₽ от Payer LLC: For invoice 2026-00001"),
            $line($later, "поступление 23.09.2026, 700\u{a0}₽ от 7712345678: For invoice 2026-00002"),
            $line($anonymous, "поступление 24.09.2026, 300\u{a0}₽ от -: Gift"),
        ], array_map(static fn (DigestLine $line): array => [self::phrase($line->text, [], 'ru'), $line->url], $digest->lines()), 'only waiting inflows go by day, the payer is named by name, else by INN');
        self::assertSame('Поступлений ждут оператора: 3', self::phrase($digest->summary(3), [], 'ru'));
    }

    private function inflow(string $uid, string $day, string $amount, ?string $inn, ?string $payer, string $purpose): Inflow
    {
        $inflow = new Inflow(new BankInflow($uid, '40702810000000000001', new \DateTimeImmutable($day), $amount, $inn, $payer, $purpose));
        $this->em->persist($inflow);
        $this->em->flush();

        return $inflow;
    }

    private function kept(KeeperFixture $keeper, SubjectFixture ...$subjects): Invoices
    {
        return new Invoices(
            self::service(InvoiceRepository::class),
            self::service(OrganizationRepository::class),
            self::service(InvoiceSettings::class),
            self::service(Documents::class),
            self::service(Notifier::class),
            self::service(Language::class),
            self::service(TranslatorInterface::class),
            $this->em,
            self::service(InvoiceSeries::class),
            [$keeper],
            $subjects,
        );
    }

    private function organization(?User $user, string $name, string $inn): Organization
    {
        $organization = new Organization($user);
        $organization->getRequisites()->setName($name)->setInn($inn);
        $this->em->persist($organization);
        $this->em->flush();

        return $organization;
    }
}

<?php

declare(strict_types=1);

namespace AdzerCMS\Invoices\Tests;

use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Account\Status;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Repository\UserRepository;
use AdzerCMS\Core\Setting\Settings;
use AdzerCMS\Core\Setting\Toggle;
use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\Browser;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\Queries;
use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\Core\Text\ValueSections;
use AdzerCMS\Invoices\Bank;
use AdzerCMS\Invoices\Entity\Invoice;
use AdzerCMS\Invoices\Invoices;
use AdzerCMS\Invoices\InvoiceSettings;
use AdzerCMS\Invoices\InvoiceStatus;
use AdzerCMS\Invoices\Repository\InvoiceRepository;
use AdzerCMS\Organizations\Entity\Organization;
use AdzerCMS\Organizations\Facsimiles;
use AdzerCMS\Organizations\Repository\OrganizationRepository;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Contracts\Translation\TranslatorInterface;

use function Symfony\Component\Clock\now;

final class InvoiceWebTest extends SchemaTestCase
{
    use Accounts;
    use Browser;
    use Configuration;
    use Queries;

    private User $user;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = $this->record('79990000010', 'buyer@example.org')->setComment('North 12');
        $this->admin = $this->record('79990000001')->setRole(Role::Admin);
        $this->em->flush();
    }

    #[Group('ACMS-INV-0004')]
    #[Group('ACMS-INV-0037')]
    #[Group('ACMS-INV-0046')]
    #[Group('ACMS-US-0006')]
    #[Group('ACMS-UI-0253')]
    public function testOrganizationsAndInvoicesWaitForActiveOperatorOrganization(): void
    {
        $this->client->loginUser($this->user);
        self::assertSame([], $this->values(), 'the section gives no address of a closed page');

        $items = [self::phrase('invoices.menu.organizations'), self::phrase('invoices.menu.invoices')];
        $offered = fn (Crawler $page): array => array_values(array_intersect($this->menu($page)[self::phrase('core.menu.record')] ?? [], $items));
        self::assertSame([], $offered($this->arrive('/profile')));
        foreach (['/invoices', '/invoices/new', '/organizations'] as $path) {
            $this->client->request('GET', $path);
            self::assertResponseStatusCodeSame(404, $path);
        }

        $this->organization(null, 'Operator LLC', '7701234567')->setActive(false);
        $this->em->flush();
        $this->client->request('GET', '/invoices');
        self::assertResponseStatusCodeSame(404, 'an inactive organization of the instance issues nothing');

        $this->organization(null, 'Second operator LLC', '7701234568');
        $page = $this->client->request('GET', '/invoices');

        self::assertResponseIsSuccessful();
        self::assertSame(['list' => 'http://localhost/invoices'], $this->values());
        self::assertSame($items, $offered($page));
        self::assertCount(1, $page->filter('.card-head [hx-get="/organizations/mine/new"]'), 'without an own organization the page of invoices asks to add one');
        self::assertCount(0, $page->filter('[hx-get="/invoices/new"]'));

        $organizations = $this->client->request('GET', '/organizations');
        self::assertResponseIsSuccessful();
        self::assertSame(self::phrase('theme.empty'), trim($organizations->filter('.empty-state p')->text()));
        self::assertCount(1, $organizations->filter('.card-head [hx-get="/organizations/mine/new"]'));
    }

    #[Group('ACMS-INV-0036')]
    #[Group('ACMS-US-0007')]
    public function testInvoicesWithoutBankModuleHaveNoTabsOfTheBank(): void
    {
        self::getContainer()->set(Bank::class, new Bank([], self::service(Settings::class), self::service(TranslatorInterface::class), $this->em));
        $this->client->loginUser($this->admin);

        self::assertSame(
            ['/admin/invoices', '/admin/invoices/acts'],
            $this->client->request('GET', '/admin/invoices')->filter('.tabs a')->each(static fn (Crawler $tab): ?string => $tab->attr('href')),
        );
        foreach (['/admin/bank', '/admin/bank?tab=link'] as $path) {
            $this->client->request('GET', $path);
            self::assertResponseStatusCodeSame(404, $path);
        }
    }

    #[Group('ACMS-INV-0001')]
    #[Group('ACMS-INV-0011')]
    #[Group('ACMS-US-0006')]
    public function testUserIssuesInvoiceToOwnOrganization(): void
    {
        $this->organization(null, 'Operator LLC', '7701234567');
        $payer = $this->organization($this->user, 'Payer LLC', '7712345678');
        $stranger = $this->organization($this->record('79990000011'), 'Stranger LLC', '7712345699');
        $this->client->loginUser($this->user);

        $page = $this->client->request('GET', '/invoices');
        self::assertCount(1, $page->filter('.card-head [hx-get="/invoices/new"]'), 'with an active organization the page issues an invoice');

        $form = $this->fragment('/invoices/new');
        self::assertCount(0, $form->filter('select'), 'the only payer and the only payee are not asked');
        self::assertCount(0, $form->filter('[name="purpose"]'), 'the service is named by the operator only');

        $this->post('/invoices/new', ['amount' => '0']);
        self::assertSame(self::phrase('invoices.refusal.amount'), self::toast($this->client->followRedirect(), 'error'));

        $this->post('/invoices/new', ['amount' => '3000', 'payer' => (string) $stranger->getId()]);
        self::assertSame(self::phrase('invoices.refusal.no_payer'), self::toast($this->client->followRedirect(), 'error'), 'the payer is an organization of the user');

        $this->post('/invoices/new', ['amount' => '3000', 'seller' => (string) $payer->getId()]);
        self::assertSame(self::phrase('invoices.refusal.no_seller'), self::toast($this->client->followRedirect(), 'error'), 'the payee is an organization of the instance');

        $this->post('/invoices/new', ['amount' => '3000', 'purpose' => 'Free of charge']);
        $invoice = self::service(InvoiceRepository::class)->pending($this->user) ?? self::fail('the invoice is not issued');
        self::assertSame(self::phrase('invoices.purpose', ['inn' => '7712345678']), $invoice->getPurpose());
        self::assertResponseRedirects(\sprintf('/invoices/%d', $invoice->getId()));
        $preview = $this->client->followRedirect();

        self::assertSame('3000.00', $invoice->getAmount());
        self::assertSame($payer->getId(), $invoice->getPayer()?->getId());
        self::assertSame(self::phrase('invoices.invoice_number', ['number' => $invoice->getNumber()]).' '.self::phrase(InvoiceStatus::Pending->label()), trim($preview->filter('.card-head h1')->text()));
        self::assertSame(self::phrase('invoices.document.invoice_title', ['number' => $invoice->getNumber(), 'date' => $invoice->getIssuedAt()]), trim(self::sheet($preview)->filter('.doc-title')->text()));
        self::assertCount(1, self::sheet($preview)->filter('.doc-qr-code'));
        self::assertCount(1, $preview->filter(\sprintf('a[href="/invoices/%d/file"]', $invoice->getId())));
        self::assertCount(0, $preview->filter(\sprintf('a[href="/invoices/%d/act"]', $invoice->getId())), 'an unpaid invoice has no act');
    }

    #[Group('ACMS-INV-0004')]
    #[Group('ACMS-INV-0005')]
    #[Group('ACMS-US-0006')]
    public function testOrganizationWithDocumentsLeavesTurnoverBySwitchOnly(): void
    {
        $invoice = $this->invoice();
        $payer = $invoice->getPayer() ?? self::fail('the invoice has no payer');
        $this->client->loginUser($this->user);
        $page = \sprintf('/organizations/mine/%d', $payer->getId());

        $this->post($page.'/drop');
        self::assertResponseRedirects($page, null, 'the refused removal stays on the page');
        self::assertSame(self::phrase('invoices.refusal.documents'), self::toast($this->client->followRedirect(), 'error'));
        self::assertNotNull(self::service(OrganizationRepository::class)->find($payer->getId()));

        $this->edit($page, ['name' => 'Payer LLC', 'inn' => '7712345678', 'active' => Toggle::Off->value]);
        self::assertResponseStatusCodeSame(204);

        self::assertFalse((self::service(OrganizationRepository::class)->find($payer->getId()) ?? self::fail('the organization is gone'))->isActive());
        self::assertSame([], self::service(Invoices::class)->payers($this->user), 'an inactive organization pays no new invoice');
        self::assertCount(1, $this->client->request('GET', '/invoices')->filter('[hx-get="/organizations/mine/new"]'));
    }

    #[Group('ACMS-UI-0010')]
    #[Group('ACMS-INV-0012')]
    #[Group('ACMS-US-0006')]
    public function testInvoiceListingComesAsFragmentOfOwnInvoices(): void
    {
        $invoice = $this->invoice();
        $stranger = $this->record('79990000020');
        $foreign = $this->invoice($stranger, '7712345699');
        $this->client->loginUser($this->user);

        $listing = $this->fragment('/invoices');

        self::assertCount(0, $listing->filter('.tabs, .sidebar-nav'), 'the fragment carries only the listing');
        self::assertSame([$invoice->getNumber()], self::firstCells($listing, 'strong'), 'the cabinet shows only own invoices');
        self::assertNotSame($invoice->getNumber(), $foreign->getNumber());
        self::assertCount(0, $listing->filter('form[action$="/pay"]'), 'the payment is marked only by the operator');
        self::assertCount(1, $listing->filter(\sprintf('form[action="/invoices/%d/cancel"]', $invoice->getId())));
    }

    #[Group('ACMS-INV-0015')]
    #[Group('ACMS-US-0006')]
    public function testUserCancelsOwnPendingInvoiceOnly(): void
    {
        $invoice = $this->invoice();
        $foreign = $this->invoice($this->record('79990000020'), '7712345699');
        $this->client->loginUser($this->user);

        $this->post(\sprintf('/invoices/%d/cancel', $foreign->getId()));
        self::assertResponseStatusCodeSame(404);

        $this->post(\sprintf('/invoices/%d/cancel', $invoice->getId()));
        self::assertSame(self::phrase('invoices.flash.cancelled', ['number' => $invoice->getNumber()]), self::toast($this->client->followRedirect(), 'success'));
        self::assertSame(InvoiceStatus::Cancelled, $this->reread($invoice)->getStatus());
        self::assertSame(InvoiceStatus::Pending, $this->reread($foreign)->getStatus());
        self::assertSame([[$invoice->getNumber()], []], [
            self::firstCells($this->fragment('/invoices?status='.InvoiceStatus::Cancelled->value), 'strong'),
            self::firstCells($this->fragment('/invoices?status='.InvoiceStatus::Pending->value), 'strong'),
        ], 'the status filter narrows the invoices');

        $this->post(\sprintf('/invoices/%d/cancel', $invoice->getId()));
        self::assertSame(self::phrase('invoices.refusal.settled'), self::toast($this->client->followRedirect(), 'error'));
    }

    #[Group('ACMS-INV-0017')]
    #[Group('ACMS-US-0006')]
    public function testDocumentsComeAsFiles(): void
    {
        $invoice = $this->invoice();
        $this->client->loginUser($this->user);

        $this->client->request('GET', \sprintf('/invoices/%d/file', $invoice->getId()));

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/pdf');
        self::assertStringStartsWith(HeaderUtils::DISPOSITION_ATTACHMENT.';', (string) $this->client->getResponse()->headers->get('Content-Disposition'));
        self::assertStringStartsWith('%PDF', (string) $this->client->getResponse()->getContent());

        foreach (['/act', '/act/file'] as $suffix) {
            $this->client->request('GET', \sprintf('/invoices/%d%s', $invoice->getId(), $suffix));
            self::assertResponseStatusCodeSame(404, 'an unpaid invoice has no act');
        }
    }

    #[Group('ACMS-INV-0024')]
    #[Group('ACMS-US-0006')]
    public function testBasisStandsInDocumentsOnlyWhenSet(): void
    {
        $invoice = $this->invoice();
        $this->client->loginUser($this->user);
        $page = \sprintf('/invoices/%d', $invoice->getId());

        self::assertCount(0, self::sheet($this->client->request('GET', $page))->filter('.doc-note'), 'an empty basis takes the line off');

        $this->configure([InvoiceSettings::BASIS => 'Contract 7 of 01.02.2026']);

        self::assertSame('Contract 7 of 01.02.2026', trim(self::sheet($this->client->request('GET', $page))->filter('.doc-note')->text()));
    }

    #[Group('ACMS-INV-0011')]
    #[Group('ACMS-INV-0012')]
    #[Group('ACMS-US-0007')]
    public function testOperatorKeepsUserOrganizationsAndInvoicesOnTheirTabs(): void
    {
        $invoice = $this->invoice();
        $second = $this->organization($this->user, 'Second payer LLC', '7712345600');
        $id = $this->user->getId();
        $this->client->loginUser($this->admin);

        $organizations = $this->client->request('GET', \sprintf('/admin/users/%d?tab=organizations', $id));
        self::assertStringContainsString('Payer LLC', $organizations->filter('table')->text());
        self::assertCount(1, $organizations->filter(\sprintf('[hx-get="/organizations/%d/new"]', $id)));

        $invoices = $this->client->request('GET', \sprintf('/admin/users/%d?tab=invoices', $id));
        self::assertCount(1, $invoices->filter(\sprintf('a[href="/invoices/%d"]', $invoice->getId())), 'the row leads to the invoice itself');
        self::assertNotContains(self::phrase('invoices.column.user'), $invoices->filter('th')->each(static fn (Crawler $column): string => trim($column->text())), 'the tab of the record has no column of the record');

        $form = $this->fragment(\sprintf('/admin/users/%d/invoice', $id));
        self::assertCount(2, $form->filter('select[name="payer"] option'), 'the payer comes from the organizations of the record');

        self::assertCount(1, $form->filter('input[name="purpose"][required]'));

        $issue = fn (string $purpose) => $this->post(\sprintf('/admin/users/%d/invoice', $id), ['amount' => '1200.50', 'payer' => (string) $second->getId(), 'purpose' => $purpose]);
        $issue(' ');
        self::assertSame(self::phrase('invoices.refusal.purpose'), self::toast($this->client->followRedirect(), 'error'));

        $issue('Site support');
        $issued = self::service(InvoiceRepository::class)->findOneBy(['amount' => '1200.50']) ?? self::fail('the operator issues no invoice');
        self::assertResponseRedirects(\sprintf('/invoices/%d', $issued->getId()));
        self::assertStringContainsString('Site support', self::sheet($this->client->followRedirect())->filter('.doc-table')->text(), 'the document names the service of the operator');
        self::assertSame($second->getId(), $issued->getPayer()?->getId());
        self::assertSame($id, $issued->getUser()->getId());
    }

    #[Group('ACMS-INV-0003')]
    #[Group('ACMS-US-0007')]
    public function testFacsimileOfOperatorStandsInDocuments(): void
    {
        $invoice = $this->invoice();
        $seller = $invoice->getSeller() ?? self::fail('the invoice has no payee');
        $this->client->loginUser($this->admin);

        $page = \sprintf('/invoices/%d', $invoice->getId());
        self::assertCount(0, self::sheet($this->client->request('GET', $page))->filter('.doc-facsimile, .doc-stamp'), 'without the images the place of the signature is empty');

        $scan = new \Imagick();
        $scan->newImage(3000, 2000, 'transparent', 'png');
        $pictures = [Facsimiles::SIGNATURE => $this->picture('signature.png'), Facsimiles::STAMP => $this->scratchFile('stamp.png', $scan->getImageBlob())];
        foreach ($pictures as $kind => $picture) {
            $this->post(\sprintf('/organizations/operator/%d/facsimile/%s', $seller->getId(), $kind), files: ['image' => $picture]);
            self::assertResponseRedirects(\sprintf('/organizations/operator/%d', $seller->getId()));
        }
        $this->post(\sprintf('/organizations/mine/%d/facsimile/%s', $seller->getId(), Facsimiles::STAMP), files: ['image' => $this->picture('stamp.png')]);
        self::assertResponseStatusCodeSame(404, 'only the organization of the instance carries the facsimile');

        $sheet = self::sheet($this->client->request('GET', $page));
        self::assertCount(2, $sheet->filter('.doc-facsimile'), 'the signature stands for the director and the accountant');
        $stamp = (string) $sheet->filter('.doc-stamp')->attr('src');
        self::assertStringStartsWith('data:image/webp;base64,', $stamp, 'the document carries the image inside');
        self::assertLessThan(3000, (getimagesizefromstring((string) base64_decode(substr($stamp, \strlen('data:image/webp;base64,')), true)) ?: [0])[0], 'a large scan is kept scaled down');

        $this->client->request('GET', \sprintf('/invoices/%d/file', $invoice->getId()));
        self::assertStringStartsWith('%PDF', (string) $this->client->getResponse()->getContent());

        $this->post(\sprintf('/organizations/operator/%d/facsimile/%s', $seller->getId(), Facsimiles::STAMP));
        self::assertCount(0, self::sheet($this->client->request('GET', $page))->filter('.doc-stamp'), 'the dropped stamp leaves the document');
    }

    #[Group('ACMS-INV-0014')]
    #[Group('ACMS-US-0007')]
    public function testOperatorMarksInvoicePaidAndActOpens(): void
    {
        $invoice = $this->invoice();
        $this->client->loginUser($this->admin);

        $listing = $this->fragment('/admin/invoices');
        self::assertCount(1, $listing->filter(\sprintf('form[action="/admin/invoices/%d/pay"][data-confirm]', $invoice->getId())), 'the mark asks first');
        $page = \sprintf('/invoices/%d', $invoice->getId());
        $actions = fn (): array => $this->client->request('GET', $page)->filter('.card-actions form')->each(static fn (Crawler $form): string => (string) $form->attr('action'));
        self::assertSame([\sprintf('/admin/invoices/%d/pay', $invoice->getId()), \sprintf('/admin/invoices/%d/cancel', $invoice->getId())], $actions(), 'the page of the invoice acts as its row');

        $this->post(\sprintf('/admin/invoices/%d/pay', $invoice->getId()), ['back' => $page]);
        self::assertResponseRedirects($page);
        $paid = $this->reread($invoice);

        self::assertSame(InvoiceStatus::Paid, $paid->getStatus());
        self::assertSame(now()->format('Y-m-d'), $paid->getPaidAt()?->format('Y-m-d'), 'the mark pays by its day');
        self::assertNotSame('', self::toast($this->client->followRedirect(), 'success'));
        self::assertSame([], $actions());

        $act = $this->client->request('GET', \sprintf('/invoices/%d/act', $invoice->getId()));
        self::assertResponseIsSuccessful();
        self::assertSame(self::phrase('invoices.document.act_title', ['number' => $paid->getActNumber(), 'date' => $paid->getPaidAt()]), trim(self::sheet($act)->filter('.doc-title')->text()));

        $this->client->loginUser($this->user);
        self::assertCount(1, $this->client->request('GET', \sprintf('/invoices/%d', $invoice->getId()))->filter(\sprintf('a[href="/invoices/%d/act"]', $invoice->getId())), 'the paid invoice leads to its act');
        $this->client->request('GET', \sprintf('/invoices/%d/act/file', $invoice->getId()));
        self::assertResponseHeaderSame('Content-Type', 'application/pdf');
    }

    #[Group('ACMS-INV-0044')]
    #[Group('ACMS-US-0006')]
    public function testOrganizationWithoutSealTakesSealPlaceOffItsDocuments(): void
    {
        $invoice = $this->invoice();
        $payer = $invoice->getPayer() ?? self::fail('the invoice has no payer');
        $this->client->loginUser($this->admin);
        $this->post(\sprintf('/admin/invoices/%d/pay', $invoice->getId()));
        $this->client->loginUser($this->user);
        $documents = [\sprintf('/invoices/%d/act', $invoice->getId()), \sprintf('/invoices/statement?organization=%d', $payer->getId())];
        $seals = fn (string $document): int => \count(array_filter(
            self::sheet($this->client->request('GET', $document))->filter('.doc-hint')->each(static fn (Crawler $hint): string => trim($hint->text())),
            static fn (string $hint): bool => self::phrase('invoices.document.seal') === $hint,
        ));

        foreach ($documents as $document) {
            self::assertSame(1, $seals($document), $document);
        }

        $this->edit(\sprintf('/organizations/mine/%d', $payer->getId()), [
            'name' => 'Payer LLC', 'inn' => '7712345678', 'active' => Toggle::On->value, 'without_seal' => Toggle::On->value,
        ]);
        self::assertResponseStatusCodeSame(204);

        foreach ($documents as $document) {
            self::assertSame(0, $seals($document), 'the mark of the organization stands over the snapshot of the invoice: '.$document);
        }
    }

    #[Group('ACMS-INV-0025')]
    #[Group('ACMS-US-0006')]
    public function testStatementShowsTurnoverOfOwnOrganizationOnly(): void
    {
        $invoice = $this->invoice();
        $payer = $invoice->getPayer() ?? self::fail('the invoice has no payer');
        $statement = \sprintf('/invoices/statement?organization=%d', $payer->getId());
        $this->client->loginUser($this->user);

        $page = $this->client->request('GET', $statement);
        self::assertResponseIsSuccessful();
        self::assertStringContainsString(self::phrase('invoices.document.statement_invoice', ['number' => $invoice->getNumber()]), self::sheet($page)->text());
        self::assertCount(1, $this->client->request('GET', '/organizations')->filter(\sprintf('[data-href="/organizations/mine/%d"]', $payer->getId())));
        self::assertCount(1, $this->client->request('GET', \sprintf('/organizations/mine/%d', $payer->getId()))->filter(\sprintf('a[href="%s"]', $statement)), 'the page of the organization leads to its statement');

        $this->client->request('GET', $statement.'&scale=month&year=2026&month=1');
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/invoices/statement/file?organization='.$payer->getId());
        self::assertResponseHeaderSame('Content-Type', 'application/pdf');

        $this->client->loginUser($this->record('79990000020'));
        foreach ([$statement, \sprintf('/invoices/%d', $invoice->getId()), \sprintf('/invoices/%d/file', $invoice->getId())] as $foreign) {
            $this->client->request('GET', $foreign);
            self::assertResponseStatusCodeSame(404, $foreign);
        }
    }

    #[Group('ACMS-INV-0061')]
    #[Group('ACMS-INV-0062')]
    #[Group('ACMS-US-0006')]
    #[Group('ACMS-US-0007')]
    public function testActsAndStatementAreTabsOfInvoices(): void
    {
        $paid = $this->invoice();
        $pending = $this->invoice($this->user, '7712345600');
        $foreign = $this->invoice($this->record('79990000020'), '7712345699');
        $act = \sprintf('/invoices/%d/act', $paid->getId());
        $tabs = static fn (Crawler $page): array => $page->filter('.tabs a')->each(static fn (Crawler $tab): string => (string) $tab->attr('href'));
        $this->client->loginUser($this->admin);
        foreach ([$paid, $foreign] as $invoice) {
            $this->post(\sprintf('/admin/invoices/%d/pay', $invoice->getId()));
        }
        $numbers = array_map(fn (Invoice $invoice): ?string => $this->reread($invoice)->getActNumber(), [$paid, $foreign]);

        self::assertSame(['/admin/invoices', '/admin/invoices/acts'], \array_slice($tabs($this->client->request('GET', '/admin/invoices')), 0, 2));
        self::assertEqualsCanonicalizing($numbers, self::firstCells($this->fragment('/admin/invoices/acts'), 'strong'));

        $this->client->loginUser($this->user);
        $page = $this->client->request('GET', '/invoices');
        self::assertSame(['/invoices', '/invoices/acts', '/invoices/statement'], $tabs($page));
        self::assertCount(1, $page->filter(\sprintf('tbody a[href="%s"]', $act)), 'the row of the paid invoice leads to its act');

        $acts = $this->client->request('GET', '/invoices/acts');
        self::assertSame([$numbers[0]], self::firstCells($acts, 'strong'), 'only the own acts');
        self::assertCount(1, $acts->filter(\sprintf('tbody a[href="%s/file"]', $act)));
        self::assertSame([], self::firstCells($this->fragment('/invoices/acts?scale=year&year=2020'), 'strong'), 'the period goes by the day of the payment');

        $named = static fn (Crawler $sheet, Invoice $invoice): bool => str_contains(self::sheet($sheet)->text(), self::phrase('invoices.document.statement_invoice', ['number' => $invoice->getNumber()]));
        $second = $pending->getPayer() ?? self::fail('the invoice has no payer');
        $statement = $this->client->request('GET', '/invoices/statement?organization='.$second->getId());
        self::assertSame([false, true], [$named($statement, $paid), $named($statement, $pending)]);
        self::assertCount(2, $statement->filter('select[name="organization"] option'), 'one of several organizations is chosen');
        self::assertSame((string) $second->getId(), $statement->filter('select[name="organization"] option[selected]')->attr('value'));
        $this->client->request('GET', '/invoices/statement');
        self::assertResponseIsSuccessful();

        $this->client->loginUser($this->record('79990000030'));
        self::assertSame(['/invoices', '/invoices/acts'], $tabs($this->client->request('GET', '/invoices')), 'no organization — no statement');
        $this->client->request('GET', '/invoices/statement');
        self::assertResponseStatusCodeSame(404);
    }

    #[Group('ACMS-CORE-0072')]
    #[Group('ACMS-UI-0030')]
    #[Group('ACMS-US-0003')]
    public function testRecordWithInvoicesGoesToArchiveInsteadOfRemoval(): void
    {
        $this->invoice();
        $id = $this->user->getId();
        $this->client->loginUser($this->admin);

        $page = $this->client->request('GET', \sprintf('/admin/users/%d', $id));
        self::assertCount(1, $page->filter('.menu input[name="status"][value="archived"]'));
        self::assertCount(0, $page->filter('form[action$="/drop"]'), 'a record with invoices is not removed');

        $this->post(\sprintf('/admin/users/%d/drop', $id));
        self::assertSame(self::phrase('invoices.user.kept'), self::toast($this->client->followRedirect(), 'error'));

        $this->post(\sprintf('/admin/users/%d/state', $id), ['status' => Status::Archived->value]);
        self::assertResponseRedirects(\sprintf('/admin/users/%d', $id));

        $archived = self::service(UserRepository::class)->find($id) ?? self::fail('the record is removed');
        self::assertSame(Status::Archived, $archived->getStatus());
        self::assertCount(1, self::service(InvoiceRepository::class)->findBy(['user' => $archived]), 'the invoices stay with the record');
        self::assertCount(0, $this->client->request('GET', \sprintf('/admin/users/%d', $id))->filter('.menu input[name="status"][value="archived"], form[action$="/drop"]'), 'the archived record with invoices carries neither action');
    }

    #[Group('ACMS-TEST-0034')]
    #[Group('ACMS-US-0007')]
    public function testListingsTakeRowsByOneQuery(): void
    {
        $seller = $this->organization(null, 'Operator LLC', '7701234567');
        $invoices = self::service(Invoices::class);
        $this->client->loginUser($this->admin);

        $this->assertListingKeepsItsQueries('/admin/invoices', function (int $from, int $to) use ($seller, $invoices): void {
            $seller = $this->em->find($seller::class, $seller->getId()) ?? self::fail('the seller is gone');
            for ($number = $from; $number <= $to; ++$number) {
                $user = $this->record(\sprintf('7999200%04d', $number))->setComment('Row '.$number);
                $payer = $this->organization($user, 'Payer '.$number, \sprintf('77100%05d', $number));
                $invoices->issue($user, $payer, $seller, (string) (100 * $number));
            }
        });
    }

    /** @return array<string, list<string>> */
    private function menu(Crawler $page): array
    {
        $groups = [];
        foreach ($page->filter('.sidebar-nav .nav-section') as $node) {
            $section = new Crawler($node);
            $groups[(string) $section->attr('aria-label')] = $section->filter('.nav-item')->each(static fn (Crawler $item): string => trim($item->text()));
        }

        return $groups;
    }

    /** @return array<string, string|int|float|list<string|int|float>> */
    private function values(): array
    {
        return self::service(ValueSections::class)->section('invoices');
    }

    private function invoice(?User $user = null, string $inn = '7712345678'): Invoice
    {
        $user ??= $this->user;
        $seller = self::service(OrganizationRepository::class)->ofOperator(true)[0] ?? $this->organization(null, 'Operator LLC', '7701234567');

        return self::service(Invoices::class)->issue($user, $this->organization($user, 'Payer LLC', $inn), $seller, '3000');
    }

    private function organization(?User $user, string $name, string $inn): Organization
    {
        $organization = new Organization($user);
        $organization->getRequisites()->setName($name)->setInn($inn);
        $this->em->persist($organization);
        $this->em->flush();

        return $organization;
    }

    private static function sheet(Crawler $page): Crawler
    {
        return new Crawler((string) $page->filter('iframe#document')->attr('srcdoc'));
    }
}

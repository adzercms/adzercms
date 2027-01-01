<?php

declare(strict_types=1);

namespace AdzerCMS\Sber\Tests;

use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Contracts\Setting\Type;
use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Setting\Catalog;
use AdzerCMS\Core\Setting\Keychain;
use AdzerCMS\Core\Setting\Settings;
use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\Browser;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\HttpAnswers;
use AdzerCMS\Core\Tests\Queries;
use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\Invoices\Bank;
use AdzerCMS\Invoices\BankFailed;
use AdzerCMS\Invoices\BankInflow;
use AdzerCMS\Invoices\BankLink;
use AdzerCMS\Invoices\ConsentBank;
use AdzerCMS\Invoices\Entity\Inflow;
use AdzerCMS\Invoices\Inflows;
use AdzerCMS\Invoices\InflowState;
use AdzerCMS\Invoices\Invoices;
use AdzerCMS\Invoices\InvoiceStatus;
use AdzerCMS\Invoices\Repository\InflowRepository;
use AdzerCMS\Invoices\Repository\InvoiceRepository;
use AdzerCMS\Organizations\Entity\Organization;
use AdzerCMS\Payments\Entity\Payment;
use AdzerCMS\Sber\SberService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Clock\now;
use function Symfony\Component\Translation\t;

final class SberBankTest extends SchemaTestCase
{
    use Accounts;
    use Browser;
    use Configuration;
    use Queries;

    private const BACK = 'https://village.example.org/admin/bank/callback';
    private const ACCOUNT = '40702810000000000001';
    private const SETTINGS = '/admin/settings/modules/sber';

    /** @var list<array{method: string, url: string, options: array<string, mixed>}> */
    private array $sent = [];

    /** @var list<JsonMockResponse> */
    private array $answers = [];

    /** @var array<string, list<array<string, mixed>>> */
    private array $days = [];

    private User $user;
    private Organization $payer;
    private Organization $seller;

    protected function setUp(): void
    {
        parent::setUp();
        self::service(HttpAnswers::class)->respond(function (string $method, string $url, array $options): JsonMockResponse {
            $this->sent[] = ['method' => $method, 'url' => $url, 'options' => $options];

            return array_shift($this->answers) ?? self::held($url, $this->days);
        });

        $this->user = $this->record('79990000010', 'buyer@example.org');
        $this->seller = $this->organization(null, 'Operator LLC', '7701234567', self::ACCOUNT);
        $this->payer = $this->organization($this->user, 'Payer LLC', '7712345678');
    }

    #[Group('ACMS-CORE-0028')]
    #[Group('ACMS-CORE-1174')]
    #[Group('ACMS-INV-0033')]
    public function testPagesLetTheBrowserReachTheBankConsent(): void
    {
        $this->client->request('GET', '/login');
        $policy = (string) $this->client->getResponse()->headers->get('Content-Security-Policy');

        foreach (self::service(SberService::class)->origins() as $origin) {
            self::assertMatchesRegularExpression(\sprintf("~form-action 'self'[^;]* %s[ ;]~", preg_quote($origin, '~')), $policy, 'without the bank address the browser drops the way of the operator to the consent of the account holder');
        }
    }

    #[Group('ACMS-INV-0033')]
    #[Group('ACMS-US-0004')]
    public function testConsentLeadsToTheBankWithStateAndStatementScope(): void
    {
        $this->application();

        $url = $this->bank()->consent('state-1', self::BACK);
        $query = self::queryOf($url);

        self::assertStringStartsWith('https://sbi.sberbank.ru:9443/ic/sso/api/v2/oauth/authorize?', $url);
        self::assertSame('code', $query['response_type'] ?? null);
        self::assertSame('application', $query['client_id'] ?? null);
        self::assertSame(self::BACK, $query['redirect_uri'] ?? null);
        self::assertSame('openid GET_STATEMENT_ACCOUNT', $query['scope'] ?? null);
        self::assertSame('state-1', $query['state'] ?? null);
        self::assertNotSame('', $query['nonce'] ?? '');
        self::assertSame(['https://sbi.sberbank.ru:9443'], $this->bank()->origins(), 'the form of the consent leaves only for the bank');
    }

    #[Group('ACMS-INV-0033')]
    #[Group('ACMS-US-0004')]
    public function testConsentWaitsForApplicationAndContainer(): void
    {
        $this->configure([SberService::CLIENT_ID => 'application', SberService::CLIENT_SECRET => 'secret']);

        try {
            $this->bank()->consent('state-1', self::BACK);
            self::fail('the consent went without the container');
        } catch (BankFailed $failure) {
            self::assertSame(self::phrase('sber.unconfigured'), self::phrase($failure->reason));
        }
        self::assertFalse($this->bank()->ready());
    }

    #[Group('ACMS-CORE-0062')]
    public function testContainerIsTakenByItsPasswordAndDroppedWithItsFiles(): void
    {
        $this->client->loginUser($this->operator());
        $field = $this->containerField();
        $upload = fn (string $password): Crawler => $this->edit(
            self::SETTINGS,
            ['pass' => [$field->name => $password]],
            ['value' => [$field->name => $this->scratchFile('sber-api.p12', $this->container())]],
        );

        $upload('another-password');
        self::assertSame(self::phrase(t('core.keychain.unreadable', ['field' => $field->label])), self::toast($this->client->followRedirect(), 'error'));
        self::assertNull(self::service(Keychain::class)->client($field), 'the container of another password is not kept');

        $upload(self::CONTAINER_PASSWORD);
        $client = self::service(Keychain::class)->client($field) ?? self::fail('the container is not kept');
        self::assertSame('sber-api.p12', self::service(Settings::class)->get($field->name));

        $this->edit(self::SETTINGS, ['drop' => [$field->name => '1']]);
        self::assertNull(self::service(Keychain::class)->client($field));
        self::assertFileDoesNotExist($client['local_cert']);
        self::assertFileDoesNotExist($client['local_pk']);
    }

    #[Group('ACMS-INV-0032')]
    #[Group('ACMS-INV-0033')]
    #[Group('ACMS-US-0004')]
    public function testAcceptedConsentKeepsRefreshTokenOverMutualTls(): void
    {
        $this->application();
        $this->answers = [self::tokens('refresh-1')];

        $this->bank()->accept('code-1', self::BACK);

        $call = $this->sent[0];
        $form = self::form($call['options']);
        $client = self::service(Keychain::class)->client($this->containerField()) ?? self::fail('the container is not kept');

        self::assertSame(['POST', 'https://fintech.sberbank.ru:9443/ic/sso/api/v2/oauth/token'], [$call['method'], $call['url']]);
        self::assertSame(
            ['grant_type' => 'authorization_code', 'code' => 'code-1', 'redirect_uri' => self::BACK, 'client_id' => 'application', 'client_secret' => 'secret'],
            $form,
        );
        self::assertSame($client['local_cert'], $call['options']['local_cert'] ?? null);
        self::assertSame($client['local_pk'], $call['options']['local_pk'] ?? null);
        self::assertIsString($call['options']['cafile'] ?? null);
        self::assertStringEndsWith('sber-roots.crt', $call['options']['cafile'], 'the call trusts the roots of the module file, not the trust of the node');
        self::assertSame('refresh-1', self::service(Settings::class)->get(SberService::REFRESH));
        self::assertTrue($this->link()->consented);
        self::assertNotNull($this->fact('sber.issued'), 'the link names the moment of the token issue');
        self::assertTrue($this->bank()->ready());
    }

    #[Group('ACMS-INV-0033')]
    #[Group('ACMS-INV-0035')]
    #[Group('ACMS-US-0004')]
    public function testEveryIssueRotatesTheRefreshToken(): void
    {
        $this->consented();
        $this->answers = [self::tokens('refresh-2'), new JsonMockResponse(['transactions' => []])];

        $this->bank()->inflows(self::ACCOUNT, new \DateTimeImmutable('2026-09-22'), false);

        $form = self::form($this->sent[0]['options']);

        self::assertSame(['refresh_token', 'refresh-1'], [$form['grant_type'] ?? null, $form['refresh_token'] ?? null]);
        self::assertSame('refresh-2', self::service(Settings::class)->get(SberService::REFRESH), 'the bank gives a new refresh token with every issue, the former one is void');
        self::assertSame('Bearer access-1', self::header($this->sent[1]['options'], 'Authorization'));
    }

    #[Group('ACMS-INV-0033')]
    #[Group('ACMS-INV-0036')]
    #[Group('ACMS-INV-0043')]
    #[Group('ACMS-US-0004')]
    public function testRevokedConsentWaitsForNewOne(): void
    {
        $this->consented();
        $this->answers = [new JsonMockResponse(['error' => 'invalid_grant', 'error_description' => 'token revoked'], ['http_code' => 400])];

        try {
            self::service(Inflows::class)->read(new \DateTimeImmutable('2026-09-23 12:00'));
            self::fail('the statement went without the consent');
        } catch (BankFailed $failure) {
            self::assertSame(self::phrase('sber.consent_revoked', ['cause' => 'token revoked']), self::phrase($failure->reason));
        }

        $link = $this->link();

        self::assertFalse($link->consented, 'the refusal of refresh takes the consent off: the link waits for a new one');
        self::assertSame(self::phrase('sber.consent_revoked', ['cause' => 'token revoked']), $link->fault);
        self::assertNotNull($link->faultAt, 'the refusal keeps its moment');
    }

    #[Group('ACMS-INV-0034')]
    #[Group('ACMS-INV-0036')]
    #[Group('ACMS-US-0004')]
    public function testSecretIsChangedByItsTerm(): void
    {
        $this->consented();
        $this->state(SberService::SECRET_CHANGED, now('-1 year')->format(\DATE_ATOM));
        $this->answers = [self::tokens('refresh-2'), new JsonMockResponse([])];
        $now = now();

        $this->bank()->maintain($now);

        $change = $this->sent[1];
        $form = self::form($change['options']);
        $fresh = $form['new_client_secret'] ?? self::fail('no new secret is sent');

        self::assertSame('https://fintech.sberbank.ru:9443/ic/sso/api/v1/change-client-secret', $change['url']);
        self::assertSame(['access-1', 'application', 'secret'], [$form['access_token'] ?? null, $form['client_id'] ?? null, $form['client_secret'] ?? null]);
        self::assertNotSame('secret', $fresh);
        self::assertSame($fresh, self::service(Settings::class)->get(SberService::CLIENT_SECRET));
        self::assertSame('', self::service(Settings::class)->get(SberService::NEXT_SECRET));
        self::assertSame($now->format(\DATE_ATOM), self::service(Settings::class)->moment(SberService::SECRET_CHANGED)?->format(\DATE_ATOM));

        $this->sent = [];
        $this->bank()->maintain($now);

        self::assertSame([], $this->sent, 'a fresh secret is not changed');
    }

    #[Group('ACMS-INV-0028')]
    #[Group('ACMS-INV-0034')]
    #[Group('ACMS-US-0004')]
    public function testConsoleKeepsTheLinkAndFailsWithItsCause(): void
    {
        $this->consented();
        $this->state(SberService::SECRET_CHANGED, now('-1 year')->format(\DATE_ATOM));
        $this->answers = [self::tokens('refresh-2'), new JsonMockResponse([])];

        self::assertSame(Command::SUCCESS, self::command('adzercms:bank')->execute([]));
        self::assertNotSame('secret', self::service(Settings::class)->get(SberService::CLIENT_SECRET), 'the run changes the secret by its term');

        $this->state(SberService::SECRET_CHANGED, now('-1 year')->format(\DATE_ATOM));
        $this->answers = [new JsonMockResponse(['error' => 'invalid_grant', 'error_description' => 'token revoked'], ['http_code' => 400])];
        self::service(CacheItemPoolInterface::class, 'cache.app')->clear();
        $failed = self::command('adzercms:bank');

        self::assertSame(Command::FAILURE, $failed->execute([]));
        self::assertStringContainsString(self::phrase('sber.consent_revoked', ['cause' => 'token revoked']), $failed->getDisplay());
    }

    #[Group('ACMS-INV-0034')]
    #[Group('ACMS-US-0004')]
    public function testInterruptedSecretChangeFinishesWithThePendingSecret(): void
    {
        $this->consented();
        $this->state(SberService::NEXT_SECRET, 'pending-secret', true);
        $this->answers = [
            new JsonMockResponse(['error' => 'invalid_client'], ['http_code' => 401]),
            self::tokens('refresh-2'),
            new JsonMockResponse(['transactions' => []]),
        ];

        $this->bank()->inflows(self::ACCOUNT, new \DateTimeImmutable('2026-09-22'), false);

        self::assertSame('pending-secret', self::form($this->sent[1]['options'])['client_secret'] ?? null);
        self::assertSame('pending-secret', self::service(Settings::class)->get(SberService::CLIENT_SECRET), 'the bank changed the secret and the answer was lost: the secret taken by the bank becomes the current one');
        self::assertSame('', self::service(Settings::class)->get(SberService::NEXT_SECRET));
    }

    #[Group('ACMS-INV-0035')]
    #[Group('ACMS-US-0007')]
    public function testStatementGivesCreditsOfEveryPage(): void
    {
        $this->consented();
        $this->answers = [
            self::tokens('refresh-2'),
            new JsonMockResponse([
                'transactions' => [
                    self::operation('op-1', 'DEBIT', ['amountRub' => ['amount' => '500.00', 'currencyName' => 'RUB']]),
                    self::operation('op-2', 'CREDIT', ['amountRub' => ['amount' => '300.00', 'currencyName' => 'RUB']]),
                ],
                '_links' => [['rel' => 'next', 'href' => '/fintech/api/v2/statement/transactions?page=2']],
            ]),
            new JsonMockResponse(['transactions' => [
                self::operation('op-3', 'CREDIT', ['amount' => ['amount' => 1250.5, 'currencyName' => 'RUB']]),
                self::operation('op-4', 'CREDIT', ['amount' => ['amount' => 10, 'currencyName' => 'USD']]),
            ]]),
        ];

        $inflows = $this->bank()->inflows(self::ACCOUNT, new \DateTimeImmutable('2026-09-22'), false);

        self::assertSame(['op-2', 'op-3'], array_map(static fn (BankInflow $inflow): string => $inflow->uid, $inflows), 'debits and other currencies are not inflows');
        self::assertSame(['300.00', '1250.50'], array_map(static fn (BankInflow $inflow): string => $inflow->amount, $inflows));
        self::assertSame(
            [self::ACCOUNT, '2026-09-22', '770000001287', 'Payer IE', 'Payment of invoice 2026-00054'],
            [$inflows[0]->account, $inflows[0]->day->format('Y-m-d'), $inflows[0]->payerInn, $inflows[0]->payerName, $inflows[0]->purpose],
        );
        $second = self::queryOf($this->sent[2]['url']);
        self::assertSame([self::ACCOUNT, '2026-09-22', '2'], [$second['accountNumber'] ?? null, $second['statementDate'] ?? null, $second['page'] ?? null]);
    }

    #[Group('ACMS-INV-0035')]
    #[Group('ACMS-US-0007')]
    public function testTodayGoesByIncrementAndEmptyDayIsNoFault(): void
    {
        $this->consented();
        $this->answers = [self::tokens('refresh-2'), new JsonMockResponse(['cause' => 'DATA_NOT_FOUND'], ['http_code' => 404])];

        self::assertSame([], $this->bank()->inflows(self::ACCOUNT, now(), true));
        self::assertStringStartsWith('https://fintech.sberbank.ru:9443/fintech/api/v2/statement/increment?', $this->sent[1]['url']);
    }

    #[Group('ACMS-INV-0035')]
    #[Group('ACMS-US-0007')]
    public function testExpiredAccessIsIssuedAgainOnce(): void
    {
        $this->consented();
        $this->answers = [
            self::tokens('refresh-2'),
            new JsonMockResponse(['cause' => 'token expired'], ['http_code' => 401]),
            self::tokens('refresh-3'),
            new JsonMockResponse(['transactions' => []]),
        ];

        self::assertSame([], $this->bank()->inflows(self::ACCOUNT, new \DateTimeImmutable('2026-09-22'), false));
        self::assertCount(4, $this->sent);
        self::assertSame('refresh-3', self::service(Settings::class)->get(SberService::REFRESH));

        $this->answers = [new JsonMockResponse(['cause' => 'token expired'], ['http_code' => 401]), self::tokens('refresh-4'), new JsonMockResponse(['cause' => 'token expired'], ['http_code' => 401])];

        try {
            $this->bank()->inflows(self::ACCOUNT, new \DateTimeImmutable('2026-09-22'), false);
            self::fail('the second expiry passed');
        } catch (BankFailed $failure) {
            self::assertSame(self::phrase('invoices.bank.no_statement', ['cause' => 'token expired']), self::phrase($failure->reason), 'the access is issued again only once');
        }
    }

    #[Group('ACMS-INV-0040')]
    #[Group('ACMS-US-0004')]
    public function testLinkNamesTheCertificateTerm(): void
    {
        $this->application();

        $term = $this->fact('sber.certificate');
        $until = $term instanceof TranslatableMessage ? $term->getParameters()['at'] ?? null : null;

        self::assertInstanceOf(\DateTimeImmutable::class, $until, 'the link names no term of the certificate');
        self::assertEqualsWithDelta(now('+1 day')->getTimestamp(), $until->getTimestamp(), 60, 'the term is the end of the certificate of the container');
    }

    #[Group('ACMS-INV-0031')]
    #[Group('ACMS-INV-0033')]
    #[Group('ACMS-INV-0036')]
    #[Group('ACMS-INV-0050')]
    #[Group('ACMS-US-0004')]
    public function testBankPageTakesConsentThroughTheBankAndShowsTheLink(): void
    {
        $this->client->loginUser($this->operator());

        $page = $this->client->request('GET', '/admin/bank?tab=link');

        self::assertSame(self::phrase('invoices.bank.no'), self::tile($page, self::phrase('invoices.bank.consented_label')));
        self::assertCount(1, $page->filter('form[action="/admin/bank/consent"]'), 'the consent is given by the button of the link tab');

        $this->post('/admin/bank/consent');
        self::assertResponseRedirects('/admin/bank?tab=link');
        self::assertSame(self::phrase('sber.unconfigured'), self::toast($this->client->followRedirect(), 'error'), 'without the application and the container the bank gives no consent');

        $this->application();
        $this->client->request('GET', '/admin/bank/callback?state=foreign&code=code-1');
        self::assertSame(self::phrase('invoices.bank.state'), self::toast($this->client->followRedirect(), 'error'), 'a return without a started consent is not taken');

        $this->post('/admin/bank/consent');
        $target = (string) $this->client->getResponse()->headers->get('Location');
        $query = self::queryOf($target);

        self::assertStringStartsWith('https://sbi.sberbank.ru:9443/ic/sso/api/v2/oauth/authorize?', $target);
        self::assertStringEndsWith('/admin/bank/callback', $query['redirect_uri'] ?? '', 'the bank returns the operator to the route of the module');

        $this->answers = [self::tokens('refresh-1')];
        $this->client->request('GET', '/admin/bank/callback?'.http_build_query(['state' => $query['state'] ?? '', 'code' => 'code-1']));
        $back = $this->client->followRedirect();

        self::assertSame(self::phrase('invoices.bank.consented'), self::toast($back, 'success'));
        self::assertSame(self::phrase('invoices.bank.yes'), self::tile($back, self::phrase('invoices.bank.consented_label')));
        self::assertSame(self::phrase($this->fact('sber.issued') ?? self::fail('the link names no token issue')), self::tile($back, self::phrase('sber.issued')));

        $this->client->request('GET', '/admin/bank/callback?'.http_build_query(['state' => $query['state'] ?? '', 'code' => 'code-1']));
        self::assertSame(self::phrase('invoices.bank.state'), self::toast($this->client->followRedirect(), 'error'), 'the state is single: a repeated return is not taken');
    }

    #[Group('ACMS-INV-0028')]
    #[Group('ACMS-US-0007')]
    public function testStatementIsReadOverActiveOperatorAccountsWithinTheWindow(): void
    {
        $this->organization(null, 'Former LLC', '7701234500', '40702810000000000002')->setActive(false);
        $this->em->flush();
        $this->consented();

        self::service(Inflows::class)->read(new \DateTimeImmutable('2026-09-23 12:00'));

        $expected = ['increment '.self::ACCOUNT.' 2026-09-23'];
        for ($back = 1; $back <= Inflows::WINDOW_DAYS; ++$back) {
            $expected[] = \sprintf('transactions %s %s', self::ACCOUNT, (new \DateTimeImmutable('2026-09-23'))->modify(\sprintf('-%d days', $back))->format('Y-m-d'));
        }

        self::assertEqualsCanonicalizing($expected, $this->asked(), 'the current day goes by increment, past days of the window by statement; the account of an inactive organization is not read');
    }

    #[Group('ACMS-INV-0027')]
    #[Group('ACMS-INV-0029')]
    #[Group('ACMS-US-0007')]
    public function testInflowPaysTheInvoiceNamedInItsPurpose(): void
    {
        $invoice = self::service(Invoices::class)->issue($this->user, $this->payer, $this->seller, '1500', new \DateTimeImmutable('2026-09-10'));
        $this->consented();
        $this->days['2026-09-22'] = [self::credit('op-1', '1500.00', \sprintf('Payment of invoice %s, no VAT', $invoice->getNumber()), '770000001287')];

        self::assertSame(['paid' => [$invoice->getNumber()], 'waiting' => 0], self::service(Inflows::class)->read(new \DateTimeImmutable('2026-09-23 12:00')));

        $inflow = $this->inflow('op-1');

        self::assertSame(InvoiceStatus::Paid, $invoice->getStatus(), 'the number in the purpose names the invoice even under another payer');
        self::assertSame('2026-09-22', $invoice->getPaidAt()?->format('Y-m-d'), 'the day of payment is the day of the inflow');
        self::assertSame(InflowState::Paid, $inflow->getState());
        self::assertSame($invoice->getId(), $inflow->getInvoice()?->getId());
        self::assertSame(
            [self::ACCOUNT, '2026-09-22', '1500.00', '770000001287', 'Payer LLC'],
            [$inflow->getAccount(), $inflow->getDay()->format('Y-m-d'), $inflow->getAmount(), $inflow->getPayerInn(), $inflow->getPayerName()],
        );
    }

    #[Group('ACMS-INV-0029')]
    #[Group('ACMS-US-0007')]
    public function testInflowWithoutNumberPaysTheOnlyInvoiceOfItsPayerAndAmount(): void
    {
        $invoices = self::service(Invoices::class);
        $invoices->issue($this->user, $this->payer, $this->seller, '900', new \DateTimeImmutable('2026-09-10'));
        $invoice = $invoices->issue($this->user, $this->payer, $this->seller, '1500', new \DateTimeImmutable('2026-09-10'));
        $this->consented();
        $this->days['2026-09-22'] = [self::credit('op-1', '1500.00', 'Payment for hosting', '7712345678')];

        self::assertSame(['paid' => [$invoice->getNumber()], 'waiting' => 0], self::service(Inflows::class)->read(new \DateTimeImmutable('2026-09-23 12:00')));
        self::assertSame(InvoiceStatus::Paid, $invoice->getStatus());
    }

    #[Group('ACMS-INV-0029')]
    #[Group('ACMS-US-0007')]
    public function testInflowWaitsForOperatorWhenItsInvoiceIsNotCertain(): void
    {
        $invoices = self::service(Invoices::class);
        $named = $invoices->issue($this->user, $this->payer, $this->seller, '1500', new \DateTimeImmutable('2026-09-10'));
        $twin = $invoices->issue($this->user, $this->payer, $this->seller, '700', new \DateTimeImmutable('2026-09-10'));
        $invoices->issue($this->user, $this->payer, $this->seller, '700', new \DateTimeImmutable('2026-09-11'));
        $this->consented();
        $this->days['2026-09-22'] = [
            self::credit('op-1', '1400.00', \sprintf('Payment of invoice %s', $named->getNumber()), '7700000000'),
            self::credit('op-2', '700.00', 'Payment for services', '7712345678'),
        ];

        self::assertSame(['paid' => [], 'waiting' => 2], self::service(Inflows::class)->read(new \DateTimeImmutable('2026-09-23 12:00')));

        self::assertSame(InvoiceStatus::Pending, $named->getStatus(), 'the amount differs from the invoice of the purpose');
        self::assertSame(InvoiceStatus::Pending, $twin->getStatus(), 'two pending invoices of the payer carry that amount');
        self::assertSame(
            [InflowState::Waiting, InflowState::Waiting],
            array_map(fn (string $uid): InflowState => $this->inflow($uid)->getState(), ['op-1', 'op-2']),
        );
    }

    #[Group('ACMS-INV-0029')]
    #[Group('ACMS-US-0007')]
    public function testWaitingInflowPaysTheInvoiceIssuedAfterIt(): void
    {
        $this->consented();
        $this->days['2026-09-22'] = [self::credit('op-1', '1500.00', 'Payment for hosting', '7712345678')];
        $inflows = self::service(Inflows::class);

        self::assertSame(['paid' => [], 'waiting' => 1], $inflows->read(new \DateTimeImmutable('2026-09-22 12:00')));

        $invoice = self::service(Invoices::class)->issue($this->user, $this->payer, $this->seller, '1500', new \DateTimeImmutable('2026-09-22'));

        self::assertSame(['paid' => [$invoice->getNumber()], 'waiting' => 0], $inflows->read(new \DateTimeImmutable('2026-09-22 18:00')),
            'each reading matches inflows awaiting the operator again');
        self::assertSame('2026-09-22', $invoice->getPaidAt()?->format('Y-m-d'));
    }

    #[Group('ACMS-INV-0049')]
    #[Group('ACMS-US-0007')]
    public function testAcquirerPayoutOfAConfirmedPaymentGoesWithoutTheOperator(): void
    {
        $confirmed = (new Payment([['name' => 'Balance', 'quantity' => 1, 'price' => '1000.00']], '1000.00', 'sbp', 'Balance', null, null, null, '/', new \DateInterval('P1D')))
            ->confirm('1000.00', '9453955051');
        $pending = new Payment([['name' => 'Balance', 'quantity' => 1, 'price' => '700.00']], '700.00', 'sbp', 'Balance', null, null, null, '/', new \DateInterval('P1D'));
        $pending->setOperationId('9453955052');
        $this->em->persist($confirmed);
        $this->em->persist($pending);
        $this->consented();
        $this->days['2026-09-22'] = [
            self::credit('op-1', '993.00', 'Top-up by SBP operation 9453955051. Terminal VILLAGE.RU', null),
            self::credit('op-2', '1001.00', 'Top-up by SBP operation 9453955051. Terminal VILLAGE.RU', null),
            self::credit('op-3', '700.00', 'Top-up by SBP operation 9453955052. Terminal VILLAGE.RU', null),
        ];

        self::assertSame(['paid' => [], 'waiting' => 0], self::service(Inflows::class)->read(new \DateTimeImmutable('2026-09-23 12:00')));
        self::assertSame(
            [InflowState::Acquired, null, null],
            array_map(fn (string $uid): ?InflowState => $this->recorded($uid)?->getState(), ['op-1', 'op-2', 'op-3']),
            'the payout names the operation of a confirmed payment and carries no more than its amount',
        );
    }

    #[Group('ACMS-INV-0045')]
    #[Group('ACMS-US-0007')]
    public function testInflowOutsideTheInstanceIsNotKept(): void
    {
        $this->organization($this->user, 'Operator LLC', '7701234567');
        $this->waiting('op-0', '100.00', null, 'Loan return');
        $this->waiting('op-6', '900.00', '7701234567', 'Transfer between own accounts');
        $this->consented();
        $this->days['2026-09-22'] = [
            self::credit('op-1', '7000.00', 'Loan by contract', '231100000000'),
            self::credit('op-2', '13200.00', 'Payment of invoice 2026-99999', '2463000000'),
            self::credit('op-3', '500.00', 'Payment by contract', '7712345678'),
            self::credit('op-4', '4000.00', 'Оплата по счету № 170 от 23.10.2026. НДС не облагается.', '7712345678'),
            self::credit('op-5', '2750.00', 'Между своими счетами', '7701234567'),
        ];

        self::assertSame(['paid' => [], 'waiting' => 1], self::service(Inflows::class)->read(new \DateTimeImmutable('2026-09-23 12:00')));
        self::assertSame(
            [null, null, null, InflowState::Waiting, null, null, null],
            array_map(fn (string $uid): ?InflowState => $this->recorded($uid)?->getState(), ['op-0', 'op-1', 'op-2', 'op-3', 'op-4', 'op-5', 'op-6']),
            'an inflow matched to nothing of the instance and paid by none of its users, naming an invoice outside the instance numbering or coming from an own organization, is not kept, a waiting one is taken off',
        );
    }

    #[DataProvider('payers')]
    #[Group('ACMS-INV-0027')]
    #[Group('ACMS-US-0007')]
    public function testInflowNamesItsPayer(string $inn, string $statement, string $shown): void
    {
        $invoice = self::service(Invoices::class)->issue($this->user, $this->payer, $this->seller, '1500', new \DateTimeImmutable('2026-09-10'));
        $this->consented();
        $this->days['2026-09-22'] = [self::credit('op-1', '1500.00', \sprintf('Payment of invoice %s', $invoice->getNumber()), $inn, payer: $statement)];

        self::service(Inflows::class)->read(new \DateTimeImmutable('2026-09-23 12:00'));

        self::assertSame($shown, $this->inflow('op-1')->getPayerName());
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function payers(): iterable
    {
        yield 'organization of a user' => ['7712345678', 'ОБЩЕСТВО С ОГРАНИЧЕННОЙ ОТВЕТСТВЕННОСТЬЮ "ПЛАТЕЛЬЩИК"', 'Payer LLC'];
        yield 'limited company' => ['7700000000', 'ОБЩЕСТВО С ОГРАНИЧЕННОЙ ОТВЕТСТВЕННОСТЬЮ "СЕВЕР-ГРУПП"', 'ООО "СЕВЕР-ГРУПП"'];
        yield 'public company' => ['7707083893', 'Публичное  акционерное общество «Сбербанк России»', 'ПАО «Сбербанк России»'];
        yield 'entrepreneur' => ['770000001287', 'ИНДИВИДУАЛЬНЫЙ ПРЕДПРИНИМАТЕЛЬ ПЕТРОВ ПЁТР ПЕТРОВИЧ', 'ИП ПЕТРОВ ПЁТР ПЕТРОВИЧ'];
        yield 'short form' => ['7710140679', 'АО "ТБанк"', 'АО "ТБанк"'];
        yield 'word of a form inside a name' => ['7700000001', 'АКЦИОНЕРНОЕ ОБЩЕСТВОВЕДЕНИЕ', 'АКЦИОНЕРНОЕ ОБЩЕСТВОВЕДЕНИЕ'];
    }

    #[Group('ACMS-INV-0027')]
    #[Group('ACMS-US-0007')]
    public function testRepeatedStatementChangesNothing(): void
    {
        $invoice = self::service(Invoices::class)->issue($this->user, $this->payer, $this->seller, '1500', new \DateTimeImmutable('2026-09-10'));
        $this->consented();
        $this->days['2026-09-22'] = [self::credit('op-1', '1500.00', \sprintf('Payment of invoice %s', $invoice->getNumber()), '7712345678')];
        $inflows = self::service(Inflows::class);

        self::assertSame(['paid' => [$invoice->getNumber()], 'waiting' => 0], $inflows->read(new \DateTimeImmutable('2026-09-22 18:00')));
        self::assertSame(['paid' => [], 'waiting' => 0], $inflows->read(new \DateTimeImmutable('2026-09-23 09:00')), 'the operation read by increment comes next day by the statement of that day');
        self::assertCount(1, self::service(InflowRepository::class)->findAll());
    }

    #[Group('ACMS-INV-0028')]
    #[Group('ACMS-US-0007')]
    public function testStatementWaitsForConsent(): void
    {
        $invoice = self::service(Invoices::class)->issue($this->user, $this->payer, $this->seller, '1500', new \DateTimeImmutable('2026-09-10'));
        $this->application();
        $this->days['2026-09-22'] = [self::credit('op-1', '1500.00', \sprintf('Payment of invoice %s', $invoice->getNumber()), '7712345678')];

        self::assertSame(['paid' => [], 'waiting' => 0], self::service(Inflows::class)->read(new \DateTimeImmutable('2026-09-23 12:00')));
        self::assertSame([], $this->sent, 'without the consent the bank is not asked');
        self::assertSame([], self::service(InflowRepository::class)->findAll());
        self::assertSame(InvoiceStatus::Pending, $invoice->getStatus());
    }

    #[Group('ACMS-INV-0028')]
    #[Group('ACMS-US-0007')]
    public function testConsoleNamesPaidInvoicesAndWaitingInflows(): void
    {
        $invoice = self::service(Invoices::class)->issue($this->user, $this->payer, $this->seller, '1500');
        $this->consented();
        $today = now()->format('Y-m-d');
        $this->days[$today] = [
            self::credit('op-1', '1500.00', \sprintf('Payment of invoice %s', $invoice->getNumber()), '7712345678', $today),
            self::credit('op-2', '99.00', 'Return of overpayment', '7712345678', $today),
        ];
        $tester = self::command('adzercms:bank');

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertStringContainsString(\sprintf('paid by statement: %s', $invoice->getNumber()), $tester->getDisplay());
        self::assertStringContainsString('inflows awaiting the operator: 1', $tester->getDisplay());
    }

    #[Group('ACMS-INV-0030')]
    #[Group('ACMS-UI-0197')]
    #[Group('ACMS-US-0007')]
    public function testOperatorSettlesWaitingInflowsByTheirDialog(): void
    {
        $invoices = self::service(Invoices::class);
        $invoice = $invoices->issue($this->user, $this->payer, $this->seller, '3000');
        $cancelled = $invoices->issue($this->user, $this->payer, $this->seller, '3000');
        self::assertNull($invoices->cancel($cancelled));
        $invoices->issue($this->user, $this->payer, $this->seller, '500');
        $paying = $this->waiting('op-1', '3000.00', '7712345678', 'Payment by contract');
        $stray = $this->waiting('op-2', '100.00', null, 'Loan return');
        $this->client->loginUser($this->operator());

        $page = $this->client->request('GET', '/admin/bank');
        $dialog = \sprintf('/admin/bank/inflows/%d', $paying->getId());
        self::assertContains($dialog, $page->filter('tbody tr')->each(static fn (Crawler $row): string => (string) $row->attr('data-record')));
        self::assertCount(0, $page->filter('tbody form'), 'the row opens its dialog, it carries no forms');
        self::assertCount(0, $page->filter('dialog[data-open]'));
        self::assertCount(2, $this->client->request('GET', '/admin/bank?record='.$paying->getId())->filter('dialog#record[data-open] select[name="invoice"] option'), 'the address of the record brings its dialog over the list');
        self::assertSame(['/admin/invoices'], $page->filter('.nav-section-admin a.nav-item.active')->each(static fn (Crawler $item): string => (string) $item->attr('href')), 'inflows are a tab of the invoices section');
        self::assertCount(1, $this->client->request('GET', '/admin/invoices')->filter('nav.tabs a[href="/admin/bank"]'));

        self::assertEqualsCanonicalizing(
            [(string) $invoice->getId(), (string) $cancelled->getId()],
            $this->client->request('GET', $dialog)->filter('select[name="invoice"] option')->each(static fn (Crawler $option): string => (string) $option->attr('value')),
            'the dialog offers issued and cancelled invoices of the same amount',
        );
        $strayDialog = $this->client->request('GET', \sprintf('/admin/bank/inflows/%d', $stray->getId()));
        self::assertCount(0, $strayDialog->filter('select[name="invoice"]'));
        self::assertSame(self::phrase('invoices.inflow.no_invoices'), trim($strayDialog->filter('.modal-body p.muted')->text()));

        $bind = $dialog.'/bind';
        $resolve = \sprintf('/admin/bank/inflows/%d/resolve', $stray->getId());

        $this->post($bind, ['invoice' => '999999']);
        self::assertSame(self::phrase('invoices.refusal.no_invoice'), self::toast($this->client->followRedirect(), 'error'));
        $this->post(\sprintf('/admin/bank/inflows/%d/bind', $stray->getId()), ['invoice' => (string) $invoice->getId()]);
        self::assertSame(self::phrase('invoices.refusal.other_amount'), self::toast($this->client->followRedirect(), 'error'));

        $this->post($bind, ['invoice' => (string) $invoice->getId()]);
        $settled = $this->client->followRedirect();

        self::assertSame(self::phrase('invoices.flash.inflow_bound', ['number' => $invoice->getNumber()]), self::toast($settled, 'success'));
        self::assertSame(InvoiceStatus::Paid, (self::service(InvoiceRepository::class)->find($invoice->getId()) ?? self::fail('the invoice does not exist'))->getStatus());
        self::assertCount(1, $settled->filter(\sprintf('a[href="/invoices/%d"]', $invoice->getId())), 'the row carries the paid invoice by link');

        $this->post($resolve);
        self::assertSame(self::phrase('invoices.flash.inflow_resolved'), self::toast($this->client->followRedirect(), 'success'));
        self::assertSame(InflowState::Resolved, $this->inflow('op-2')->getState());
        $states = fn (InflowState $state): array => $this->fragment('/admin/bank?state='.$state->value)->filter('tbody tr')->each(static fn (Crawler $row): string => (string) $row->attr('data-record'));
        self::assertSame([[$dialog], [\sprintf('/admin/bank/inflows/%d', $stray->getId())], []], [$states(InflowState::Paid), $states(InflowState::Resolved), $states(InflowState::Waiting)],
            'the state filter narrows the inflows');

        foreach ([[$resolve, []], [$bind, ['invoice' => (string) $invoice->getId()]]] as [$url, $fields]) {
            $this->post($url, $fields);
            self::assertSame(self::phrase('invoices.refusal.inflow_settled'), self::toast($this->client->followRedirect(), 'error'));
        }

        self::assertCount(0, $this->client->request('GET', $dialog)->filter('form[method="post"]'), 'a settled inflow carries no actions');
    }

    #[Group('ACMS-TEST-0034')]
    #[Group('ACMS-US-0007')]
    public function testInflowListingTakesRowsByOneQuery(): void
    {
        $invoices = self::service(Invoices::class);
        $this->client->loginUser($this->operator());

        $this->assertListingKeepsItsQueries('/admin/bank', function (int $from, int $to) use ($invoices): void {
            $user = $this->em->find(User::class, $this->user->getId()) ?? self::fail('the user is gone');
            $payer = $this->em->find(Organization::class, $this->payer->getId()) ?? self::fail('the payer is gone');
            $seller = $this->em->find(Organization::class, $this->seller->getId()) ?? self::fail('the seller is gone');
            for ($number = $from; $number <= $to; ++$number) {
                $invoice = $invoices->issue($user, $payer, $seller, (string) $number);
                $inflow = $this->waiting('op-'.$number, $invoice->getAmount(), '7712345678', 'Row '.$number);
                $invoices->pay($invoice);
                $inflow->settle($invoice);
            }
            $this->em->flush();
        });
    }

    private function bank(): ConsentBank
    {
        $bank = self::service(Bank::class)->module();

        return $bank instanceof ConsentBank ? $bank : self::fail('the bank module with the consent is not selected');
    }

    private function link(): BankLink
    {
        return self::service(Bank::class)->link() ?? self::fail('the bank module is not selected');
    }

    private function fact(string $label): ?TranslatableInterface
    {
        foreach ($this->link()->facts as $fact) {
            if (self::phrase($fact->label) === self::phrase($label)) {
                return $fact->value;
            }
        }

        return self::fail('the link names no fact '.$label);
    }

    private function operator(): User
    {
        $operator = $this->record('79990000001')->setRole(Role::Admin);
        $this->em->flush();

        return $operator;
    }

    private function organization(?User $user, string $name, string $inn, ?string $account = null): Organization
    {
        $organization = new Organization($user);
        $organization->getRequisites()->setName($name)->setInn($inn)->setBankAccount($account);
        $this->em->persist($organization);
        $this->em->flush();

        return $organization;
    }

    private function waiting(string $uid, string $amount, ?string $inn, string $purpose): Inflow
    {
        $inflow = new Inflow(new BankInflow($uid, self::ACCOUNT, new \DateTimeImmutable('2026-09-22'), $amount, $inn, 'Payer LLC', $purpose));
        $this->em->persist($inflow);
        $this->em->flush();

        return $inflow;
    }

    private function inflow(string $uid): Inflow
    {
        return $this->recorded($uid) ?? self::fail('no inflow '.$uid);
    }

    private function recorded(string $uid): ?Inflow
    {
        return self::service(InflowRepository::class)->findOneBy(['uid' => $uid]);
    }

    private function containerField(): Field
    {
        return self::service(Catalog::class)->fields()[SberService::CONTAINER] ?? self::fail('the container is not in the catalog');
    }

    private function application(): void
    {
        $this->configure([SberService::CLIENT_ID => 'application', SberService::CLIENT_SECRET => 'secret']);
        $this->keepContainer(SberService::CONTAINER);
    }

    private function consented(): void
    {
        $this->application();
        $this->state(SberService::REFRESH, 'refresh-1', true);
        $this->state(SberService::SECRET_CHANGED, now()->format(\DATE_ATOM));
    }

    private function state(string $name, string $value, bool $secret = false): void
    {
        self::assertNull(self::service(Settings::class)->save(new Field($name, t('sber.state'), $secret ? Type::Secret : Type::Text), $value));
        $this->em->flush();
    }

    /** @return list<string> */
    private function asked(): array
    {
        $asked = [];
        foreach ($this->sent as $call) {
            if (str_contains($call['url'], '/statement/')) {
                $query = self::queryOf($call['url']);
                $asked[] = \sprintf('%s %s %s', basename((string) parse_url($call['url'], \PHP_URL_PATH)), $query['accountNumber'] ?? '', $query['statementDate'] ?? '');
            }
        }

        return $asked;
    }

    private static function tokens(string $refresh): JsonMockResponse
    {
        return new JsonMockResponse(['access_token' => 'access-1', 'refresh_token' => $refresh, 'token_type' => 'Bearer', 'expires_in' => 3600]);
    }

    /**
     * @param array<string, mixed> $fields
     *
     * @return array<string, mixed>
     */
    private static function operation(string $uid, string $direction, array $fields): array
    {
        return $fields + [
            'uuid' => $uid,
            'operationDate' => '2026-09-22T10:15:00',
            'direction' => $direction,
            'paymentPurpose' => 'Payment of invoice 2026-00054',
            'rurTransfer' => ['payerInn' => '770000001287', 'payerName' => 'Payer IE'],
        ];
    }

    /** @return array<string, mixed> */
    private static function credit(string $uid, string $amount, string $purpose, ?string $inn, string $day = '2026-09-22', string $payer = 'Payer LLC'): array
    {
        return self::operation($uid, 'CREDIT', [
            'operationDate' => $day.'T10:15:00',
            'amountRub' => ['amount' => $amount, 'currencyName' => 'RUB'],
            'paymentPurpose' => $purpose,
            'rurTransfer' => ['payerInn' => $inn, 'payerName' => $payer],
        ]);
    }

    /** @param array<string, list<array<string, mixed>>> $days */
    private static function held(string $url, array $days): JsonMockResponse
    {
        $day = self::queryOf($url)['statementDate'] ?? '';

        return match (true) {
            str_contains($url, '/oauth/token') => self::tokens('refresh-2'),
            str_contains($url, '/statement/') && isset($days[$day]) => new JsonMockResponse(['transactions' => $days[$day]]),
            str_contains($url, '/statement/') => new JsonMockResponse(['cause' => 'DATA_NOT_FOUND'], ['http_code' => 404]),
            default => new JsonMockResponse(['cause' => 'no answer is set'], ['http_code' => 500]),
        };
    }

    /** @return array<string> */
    private static function queryOf(string $url): array
    {
        parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);

        return array_filter($query, \is_string(...));
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array<string>
     */
    private static function form(array $options): array
    {
        parse_str(\is_string($options['body'] ?? null) ? $options['body'] : '', $form);

        return array_filter($form, \is_string(...));
    }

    /** @param array<string, mixed> $options */
    private static function header(array $options, string $name): string
    {
        foreach (\is_array($options['headers'] ?? null) ? $options['headers'] : [] as $line) {
            if (\is_string($line) && str_starts_with($line, $name.': ')) {
                return substr($line, \strlen($name) + 2);
            }
        }

        return self::fail(\sprintf('the request carries no header %s', $name));
    }
}

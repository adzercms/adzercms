<?php

declare(strict_types=1);

namespace AdzerCMS\TBankBusiness\Tests;

use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\Browser;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\HttpAnswers;
use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\Invoices\Bank;
use AdzerCMS\Invoices\BankFailed;
use AdzerCMS\Invoices\BankInflow;
use AdzerCMS\Invoices\BankService;
use AdzerCMS\TBankBusiness\TBankBusinessService;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpClient\Response\JsonMockResponse;

final class TBankBusinessBankTest extends SchemaTestCase
{
    use Accounts;
    use Browser;
    use Configuration;

    private const ACCOUNT = '40702810000000000001';
    private const DAY = '2026-09-22';

    /** @var list<array{url: string, query: mixed, authorization: mixed}> */
    private array $sent = [];

    /** @var list<JsonMockResponse> */
    private array $answers = [];

    protected function setUp(): void
    {
        parent::setUp();
        self::service(HttpAnswers::class)->respond(function (string $method, string $url, array $options): JsonMockResponse {
            $headers = \is_array($options['normalized_headers'] ?? null) ? $options['normalized_headers'] : [];
            $this->sent[] = ['url' => $url, 'query' => $options['query'] ?? null, 'authorization' => $headers['authorization'][0] ?? null];

            return array_shift($this->answers) ?? new JsonMockResponse(['errorMessage' => 'no answer is set'], ['http_code' => 500]);
        });
        $this->configure([TBankBusinessService::TOKEN => 'token-1']);
    }

    #[Group('ACMS-INV-0041')]
    #[Group('ACMS-INV-0042')]
    #[Group('ACMS-US-0007')]
    public function testStatementGivesPostedRubleCreditsOfTheInstanceDay(): void
    {
        $this->answers = [new JsonMockResponse(['operations' => [
            self::operation('op-1', 'Debit', 500),
            self::operation('op-2', 'Credit', 1250.5),
            self::operation('op-3', 'Credit', 10, '840'),
            self::operation('op-4', 'Credit', 300),
        ]])];

        $inflows = $this->bank()->inflows(self::ACCOUNT, new \DateTimeImmutable(self::DAY, new \DateTimeZone('Europe/Moscow')), false);

        self::assertStringStartsWith('https://business.tbank.ru/openapi/api/v1/statement?', $this->sent[0]['url']);
        self::assertSame('Authorization: Bearer token-1', $this->sent[0]['authorization']);
        self::assertSame(
            ['accountNumber' => self::ACCOUNT, 'from' => '2026-09-21T21:00:00Z', 'to' => '2026-09-22T21:00:00Z', 'operationStatus' => 'Transaction', 'limit' => TBankBusinessService::LIMIT],
            $this->sent[0]['query'],
            'the day of the instance zone goes to the bank as its period in UTC, posted operations only',
        );
        self::assertSame(['op-2', 'op-4'], self::uids($inflows), 'debits and other currencies are not inflows');
        self::assertSame(['1250.50', '300.00'], array_map(static fn (BankInflow $inflow): string => $inflow->amount, $inflows));
        self::assertSame(
            [self::ACCOUNT, self::DAY, '770000001287', 'Payer IE', 'Payment of invoice 2026-00054'],
            [$inflows[0]->account, $inflows[0]->day->format('Y-m-d'), $inflows[0]->payerInn, $inflows[0]->payerName, $inflows[0]->purpose],
            'the inflow takes the day of the period, not the UTC date of the operation',
        );
    }

    #[Group('ACMS-INV-0042')]
    #[Group('ACMS-US-0007')]
    public function testStatementGoesByCursorUntilTheLastPortion(): void
    {
        $full = array_fill(0, TBankBusinessService::LIMIT, self::operation('op-0', 'Debit', 1));
        $this->answers = [
            new JsonMockResponse(['operations' => $full, 'nextCursor' => 'cursor-1']),
            new JsonMockResponse(['operations' => [self::operation('op-1', 'Credit', 100), ...\array_slice($full, 1)]]),
            new JsonMockResponse(['operations' => [self::operation('op-2', 'Credit', 200)], 'nextCursor' => 'cursor-2']),
        ];
        $day = new \DateTimeImmutable(self::DAY);

        self::assertSame(['op-1'], self::uids($this->bank()->inflows(self::ACCOUNT, $day, false)));
        self::assertSame(['op-2'], self::uids($this->bank()->inflows(self::ACCOUNT, $day, true)));
        self::assertCount(3, $this->sent, 'a portion without the cursor or shorter than the limit is the last one');
        self::assertIsArray($this->sent[0]['query']);
        self::assertIsArray($this->sent[1]['query']);
        self::assertArrayNotHasKey('cursor', $this->sent[0]['query']);
        self::assertSame('cursor-1', $this->sent[1]['query']['cursor'] ?? null);
    }

    #[Group('ACMS-INV-0042')]
    #[Group('ACMS-US-0007')]
    public function testRefusalNamesTheCauseOfTheBank(): void
    {
        $this->answers = [
            new JsonMockResponse(['errorMessage' => 'Token is invalid', 'errorCode' => 'UNAUTHORIZED'], ['http_code' => 401]),
            new JsonMockResponse(['errorCode' => 'INTERNAL'], ['http_code' => 503]),
        ];

        foreach (['Token is invalid', '503'] as $cause) {
            try {
                $this->bank()->inflows(self::ACCOUNT, new \DateTimeImmutable(self::DAY), false);
                self::fail('the refusal of the bank gave a statement');
            } catch (BankFailed $failure) {
                self::assertSame(self::phrase('invoices.bank.no_statement', ['cause' => $cause]), self::phrase($failure->reason), 'the cause is the message of the bank, without it the answer code');
            }
        }
    }

    #[Group('ACMS-INV-0036')]
    #[Group('ACMS-US-0004')]
    public function testBankLinkGoesWithoutConsent(): void
    {
        $this->admin();

        $page = $this->client->request('GET', '/admin/bank?tab=link');

        self::assertResponseIsSuccessful();
        self::assertCount(0, $page->filter('form[action="/admin/bank/consent"]'), 'the bank without the consent of the account holder offers no consent');
        self::assertSame([self::phrase('core.column.status')], $page->filter('.info-label')->each(static fn (Crawler $label): string => trim($label->text())));
        self::assertSame(self::phrase('core.state.active'), self::tile($page, self::phrase('core.column.status')), 'a set token without refusals is a working link');

        $this->post('/admin/bank/consent');
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', '/admin/bank/callback?state=state-1&code=code-1');
        self::assertResponseStatusCodeSame(404);
    }

    private function bank(): BankService
    {
        return self::service(Bank::class)->module() ?? self::fail('the bank module is not selected');
    }

    /**
     * @param list<BankInflow> $inflows
     *
     * @return list<string>
     */
    private static function uids(array $inflows): array
    {
        return array_map(static fn (BankInflow $inflow): string => $inflow->uid, $inflows);
    }

    /** @return array<string, mixed> */
    private static function operation(string $uid, string $type, int|float $amount, string $currency = '643'): array
    {
        return [
            'operationId' => $uid,
            'operationDate' => '2026-09-21T22:15:00Z',
            'operationStatus' => 'Transaction',
            'typeOfOperation' => $type,
            'accountAmount' => $amount,
            'accountCurrencyDigitalCode' => $currency,
            'payPurpose' => 'Payment of invoice 2026-00054',
            'counterParty' => ['inn' => '770000001287', 'name' => 'Payer IE'],
        ];
    }
}

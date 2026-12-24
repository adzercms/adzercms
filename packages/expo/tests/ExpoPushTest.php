<?php

declare(strict_types=1);

namespace AdzerCMS\Expo\Tests;

use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\HttpAnswers;
use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\Expo\ExpoPush;
use AdzerCMS\Mobile\Message;
use AdzerCMS\Mobile\PushFailed;
use AdzerCMS\Mobile\Receipts;
use AdzerCMS\Mobile\Tickets;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;

final class ExpoPushTest extends SchemaTestCase
{
    use Configuration;

    private const SEND = 'POST https://exp.host/--/api/v2/push/send';
    private const RECEIPTS = 'POST https://exp.host/--/api/v2/push/getReceipts';

    /** @var list<array{url: string, auth: string, body: mixed}> */
    private array $requests = [];

    /** @var list<MockResponse|\Throwable> */
    private array $answers = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->configure([ExpoPush::ACCESS_TOKEN => 'expo-access']);
        self::service(HttpAnswers::class)->respond(function (string $method, string $url, array $options): MockResponse {
            $this->requests[] = [
                'url' => $method.' '.$url,
                'auth' => 1 === preg_match('/^authorization: (.+)$/mi', implode("\n", (array) $options['headers']), $found) ? trim($found[1]) : '',
                'body' => json_decode((string) $options['body'], true),
            ];
            $answer = array_shift($this->answers) ?? self::fail('Expo got an unexpected request');
            if ($answer instanceof \Throwable) {
                throw $answer;
            }

            return $answer;
        });
    }

    /** @return iterable<string, array{MockResponse|\Throwable, string}> */
    public static function refusals(): iterable
    {
        yield 'the service refuses the whole request' => [new JsonMockResponse(['errors' => [['code' => 'TOO_MANY_REQUESTS', 'message' => 'The project is sending too many notifications']]], ['http_code' => 429]), 'Expo refused send with 429 TOO_MANY_REQUESTS'];
        yield 'the access token is wrong' => [new JsonMockResponse(['errors' => [['code' => 'UNAUTHORIZED', 'message' => 'The bearer token is invalid']]], ['http_code' => 401]), 'Expo refused send with 401 UNAUTHORIZED'];
        yield 'the service is silent' => [new TransportException('Expo is silent'), 'Expo did not answer send: Expo is silent'];
    }

    #[Group('ACMS-MOB-0009')]
    public function testTicketsGiveReceiptsAndGoneDevices(): void
    {
        $tokens = ['ExponentPushToken[0]', 'ExpoPushToken[1]', 'ExponentPushToken[2]'];
        $this->answers = [new JsonMockResponse(['data' => [
            ['status' => 'error', 'message' => '"ExponentPushToken[0]" is not a registered push notification recipient', 'details' => ['error' => ExpoPush::GONE, 'expoPushToken' => $tokens[0]]],
            ['status' => 'error', 'message' => 'Message too big', 'details' => ['error' => 'MessageTooBig']],
            ['status' => 'ok', 'id' => 'receipt-2'],
        ]])];

        $sent = self::service(ExpoPush::class)->send($tokens, new Message('Two for one', 'Till Sunday', ['section' => 'news', 'id' => 7]));

        self::assertSame([self::SEND], array_column($this->requests, 'url'));
        self::assertSame(['Bearer expo-access'], array_column($this->requests, 'auth'));
        self::assertSame(array_map(static fn (string $token): array => ['to' => $token, 'title' => 'Two for one', 'body' => 'Till Sunday', 'data' => ['section' => 'news', 'id' => 7]], $tokens), $this->requests[0]['body'] ?? null);
        self::assertEquals(new Tickets([$tokens[2] => 'receipt-2'], [$tokens[0]], [$tokens[1] => 'MessageTooBig']), $sent);
    }

    #[Group('ACMS-MOB-0009')]
    public function testReceiptsAnswerGoneDevicesAndRefusals(): void
    {
        $this->answers = [new JsonMockResponse(['data' => [
            'delivered' => ['status' => 'ok'],
            'gone' => ['status' => 'error', 'message' => 'The device cannot receive push notifications anymore', 'details' => ['error' => ExpoPush::GONE]],
            'throttled' => ['status' => 'error', 'message' => 'Too many messages', 'details' => ['error' => 'MessageRateExceeded']],
        ]])];

        $answers = self::service(ExpoPush::class)->receipts(['delivered', 'gone', 'throttled', 'pending']);

        self::assertSame([['url' => self::RECEIPTS, 'auth' => 'Bearer expo-access', 'body' => ['ids' => ['delivered', 'gone', 'throttled', 'pending']]]], $this->requests);
        self::assertEquals(new Receipts(['delivered'], ['gone'], ['throttled' => 'MessageRateExceeded']), $answers);
    }

    #[Group('ACMS-MOB-0009')]
    #[DataProvider('refusals')]
    public function testRefusedRequestFailsThePortion(MockResponse|\Throwable $refusal, string $reason): void
    {
        $this->answers = [$refusal];

        $this->expectExceptionObject(new PushFailed($reason));

        self::service(ExpoPush::class)->send(['ExponentPushToken[0]'], new Message('Two for one'));
    }
}

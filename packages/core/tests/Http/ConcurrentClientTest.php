<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Http;

use AdzerCMS\Core\Http\ConcurrentClient;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\CurlHttpClient;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpClient\Response\StreamableInterface;
use Symfony\Contracts\HttpClient\Exception\ServerExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;

#[Group('ACMS-CORE-1403')]
final class ConcurrentClientTest extends TestCase
{
    private const HOST = 'https://service.test/';

    /** @var list<string> */
    private array $sent = [];
    /** @var list<mixed> */
    private array $terms = [];

    public function testTheStepsOfAQuestionGoInTheirOrderBesideTheStepsOfItsNeighbour(): void
    {
        $client = $this->client();

        $told = $client->ask([
            'first' => fn (): string => $this->steps($client, 'a', 3),
            'second' => fn (): string => $this->steps($client, 'b', 2),
            'silent' => static fn (): string => 'no request',
        ]);

        self::assertSame(['first' => 'a1 a2 a3', 'second' => 'b1 b2', 'silent' => 'no request'], $told);
        self::assertSame(['a1', 'b1', 'a2', 'b2', 'a3'], $this->sent);
    }

    public function testANestedSetWaitsBesideTheNeighboursOfItsQuestion(): void
    {
        $client = $this->client();

        $told = $client->ask([
            fn (): array => $client->ask([
                'left' => fn (): string => $this->steps($client, 'a', 2),
                'right' => fn (): string => $this->steps($client, 'b', 2),
            ]),
            fn (): string => $this->steps($client, 'c', 2),
        ]);

        self::assertSame([['left' => 'a1 a2', 'right' => 'b1 b2'], 'c1 c2'], $told);
        self::assertSame(['a1', 'b1', 'c1', 'a2', 'b2', 'c2'], $this->sent);
    }

    public function testAnExceptionOfAQuestionIsThrownAfterTheEndOfTheOthers(): void
    {
        $client = $this->client();
        $thrown = new \LogicException('first');
        $ended = null;

        try {
            $client->ask([
                static fn () => throw $thrown,
                function () use ($client, &$ended): void {
                    $ended = $this->steps($client, 'b', 2);
                },
                static fn () => throw new \LogicException('second'),
            ]);
            self::fail('the exception is lost');
        } catch (\LogicException $caught) {
            self::assertSame([$thrown, 'b1 b2'], [$caught, $ended]);
        }
    }

    public function testARefusalOfAServiceIsTheOneOfItsOwnQuestion(): void
    {
        $client = $this->client(static fn (string $step): MockResponse => match ($step) {
            'broken' => new MockResponse([$step, new TransportException('reset')]),
            'failed' => new MockResponse($step, ['http_code' => 500]),
            default => new MockResponse($step),
        });
        $asked = static fn (string $step): \Closure => static function () use ($client, $step): string {
            try {
                return $client->request('GET', self::HOST.$step)->getContent();
            } catch (TransportExceptionInterface|ServerExceptionInterface $failure) {
                return $failure::class;
            }
        };

        [$broken, $failed, $whole] = $client->ask([$asked('broken'), $asked('failed'), $asked('whole')]);

        self::assertSame(TransportException::class, $broken);
        self::assertTrue(is_a($failed, ServerExceptionInterface::class, true));
        self::assertSame('whole', $whole);
    }

    public function testTheBodyIsReadAsAStreamToo(): void
    {
        $client = $this->client();

        [$told] = $client->ask([static function () use ($client): array {
            $response = $client->request('GET', self::HOST.'resource');
            self::assertInstanceOf(StreamableInterface::class, $response);
            $chunks = '';
            foreach ($client->stream($beside = $client->request('GET', self::HOST.'chunks')) as $owner => $chunk) {
                self::assertSame($beside, $owner);
                $chunks .= $chunk->getContent();
            }

            return [stream_get_contents($response->toStream()), $chunks];
        }]);

        self::assertSame(['resource', 'chunks'], $told);
    }

    #[TestWith([10.0, null, 10.0])]
    #[TestWith([10.0, 60, 10.0])]
    #[TestWith([10.0, 5, 5.0])]
    #[TestWith([0.0, 5, 0.001])]
    #[TestWith([\INF, 5, 5.0])]
    #[TestWith([\INF, null, 0.0])]
    public function testARequestTakesWhatIsLeftOfTheTermOfItsSet(float $limit, ?int $own, float $taken): void
    {
        $client = $this->client(limit: $limit);

        $client->ask([fn () => $client->ask([static fn () => $client->request('GET', self::HOST, null === $own ? [] : ['max_duration' => $own])->getContent()])]);

        self::assertEqualsWithDelta($taken, $this->terms[0], 1);
        self::assertLessThanOrEqual($taken, $this->terms[0]);
    }

    public function testTheTermOfASetIsOneForAllItsSilentServices(): void
    {
        $silent = stream_socket_server('tcp://127.0.0.1:0');
        self::assertIsResource($silent);
        $client = new ConcurrentClient(new CurlHttpClient(), 0.3);
        $asked = static function () use ($client, $silent): int {
            $refused = 0;
            foreach (range(1, 3) as $step) {
                try {
                    $client->request('GET', 'http://'.stream_socket_get_name($silent, false).'/')->getContent();
                } catch (TransportExceptionInterface) {
                    ++$refused;
                }
            }

            return $refused;
        };

        $started = hrtime(true);
        $told = $client->ask([$asked, $asked]);
        $passed = (hrtime(true) - $started) / 1e9;
        fclose($silent);

        self::assertSame([3, 3], $told);
        self::assertGreaterThanOrEqual(0.3, $passed);
        self::assertLessThan(0.6, $passed);
    }

    /** @param ?\Closure(string): MockResponse $answer */
    private function client(?\Closure $answer = null, float $limit = \INF): ConcurrentClient
    {
        return new ConcurrentClient(new MockHttpClient(function (string $method, string $url, array $options) use ($answer): MockResponse {
            $this->sent[] = $step = substr($url, \strlen(self::HOST));
            $this->terms[] = $options['max_duration'];

            return null === $answer ? new MockResponse('' === $step ? 'root' : $step) : $answer($step);
        }), $limit);
    }

    private function steps(ConcurrentClient $client, string $name, int $count): string
    {
        return implode(' ', array_map(static fn (int $step): string => $client->request('GET', self::HOST.$name.$step)->getContent(), range(1, $count)));
    }
}

<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Http;

use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;
use Symfony\Component\HttpClient\DecoratorTrait;
use Symfony\Component\HttpClient\Response\ResponseStream;
use Symfony\Component\HttpClient\Response\StreamableInterface;
use Symfony\Contracts\HttpClient\ChunkInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;
use Symfony\Contracts\HttpClient\ResponseStreamInterface;
use Symfony\Contracts\Service\ResetInterface;

// ACMS-CORE-1403
/** @phpstan-type Answer array{ResponseInterface, ?TransportExceptionInterface} */
#[AsDecorator('http_client')]
final class ConcurrentClient implements HttpClientInterface, ResetInterface
{
    use DecoratorTrait;

    public const LIMIT = 10;
    private const SHORTEST = 0.001;

    /** @var \WeakMap<\Fiber<mixed, mixed, mixed, mixed>, float> */
    private readonly \WeakMap $deadlines;

    public function __construct(#[AutowireDecorated] HttpClientInterface $client, private readonly ?float $limit = null)
    {
        $this->client = $client;
        $this->deadlines = new \WeakMap();
    }

    /**
     * @template T of int|float
     *
     * @param T $console
     *
     * @return T|self::LIMIT seconds a page waits for, $console outside of the web
     */
    public static function limit(int|float $console): int|float
    {
        return 'cli' === \PHP_SAPI ? $console : self::LIMIT;
    }

    /**
     * @template K of array-key
     * @template T
     *
     * @param array<K, \Closure(): T> $questions
     *
     * @return array<K, T> the first exception of a question is thrown after the end of the others
     */
    public function ask(array $questions): array
    {
        $asker = $this->asker();
        $deadline = null === $asker ? self::moment() + ($this->limit ?? self::limit(\INF)) : $this->deadlines[$asker];
        $fibers = array_map(static fn (\Closure $question): \Fiber => new \Fiber($question), $questions);
        $awaited = [];
        $failure = null;

        $move = static function (int|string $place, \Closure $step) use (&$awaited, &$failure): void {
            try {
                $awaited[$place] = $step() ?? [];
            } catch (\Throwable $thrown) {
                $awaited[$place] = [];
                $failure ??= $thrown;
            }
        };

        foreach ($fibers as $place => $fiber) {
            $this->deadlines[$fiber] = $deadline;
            $move($place, $fiber->start(...));
        }

        while ([] !== $responses = array_merge(...array_values($awaited))) {
            /** @var Answer $answer */
            $answer = null === $asker ? $this->answered($responses) : \Fiber::suspend($responses);

            foreach (array_keys(array_filter($awaited, static fn (array $own): bool => \in_array($answer[0], $own, true))) as $place) {
                $move($place, static fn (): mixed => $fibers[$place]->resume($answer));
            }
        }

        if (null !== $failure) {
            throw $failure;
        }

        return array_map(static fn (\Fiber $fiber): mixed => $fiber->getReturn(), $fibers);
    }

    /** @param array<string, mixed> $options */
    public function request(string $method, string $url, array $options = []): ResponseInterface
    {
        $asker = $this->asker();

        if (null === $asker) {
            return $this->client->request($method, $url, $options);
        }

        $left = max(self::SHORTEST, $this->deadlines[$asker] - self::moment());

        if (is_finite($left)) {
            $options['max_duration'] = min($left, ($options['max_duration'] ?? 0) ?: $left);
        }

        $response = $this->client->request($method, $url, $options);

        return $response instanceof StreamableInterface && true === ($options['buffer'] ?? true) ? new ConcurrentResponse($this, $response) : $response;
    }

    public function stream(ResponseInterface|iterable $responses, ?float $timeout = null): ResponseStreamInterface
    {
        return new ResponseStream($this->streamed($responses instanceof ResponseInterface ? [$responses] : $responses, $timeout));
    }

    /** @throws TransportExceptionInterface */
    public function await(ResponseInterface $response): void
    {
        if (null === $this->asker() || null !== $response->getInfo('error')) {
            return;
        }

        /** @var Answer $answer */
        $answer = \Fiber::suspend([$response]);

        if (null !== $answer[1]) {
            throw $answer[1];
        }
    }

    /**
     * @param non-empty-array<ResponseInterface> $responses
     *
     * @return Answer
     */
    private function answered(array $responses): array
    {
        foreach ($this->client->stream($responses, -0.0) as $response => $chunk) {
            try {
                if ($chunk->isFirst()) {
                    $response->getStatusCode();
                }
                if ($chunk->isLast()) {
                    return [$response, null];
                }
            } catch (TransportExceptionInterface $failure) {
                return [$response, $failure];
            }
        }

        return [$responses[array_key_first($responses)], null];
    }

    /**
     * @param iterable<ResponseInterface> $responses
     *
     * @return \Generator<ResponseInterface, ChunkInterface>
     */
    private function streamed(iterable $responses, ?float $timeout): \Generator
    {
        /** @var \SplObjectStorage<ResponseInterface, ResponseInterface> $outer */
        $outer = new \SplObjectStorage();
        foreach ($responses as $response) {
            $outer[$response instanceof ConcurrentResponse ? $response->response : $response] = $response;
        }

        foreach ($this->client->stream(iterator_to_array($outer, false), $timeout) as $response => $chunk) {
            yield $outer[$response] => $chunk;
        }
    }

    /** @return ?\Fiber<mixed, mixed, mixed, mixed> */
    private function asker(): ?\Fiber
    {
        $fiber = \Fiber::getCurrent();

        return null !== $fiber && isset($this->deadlines[$fiber]) ? $fiber : null;
    }

    private static function moment(): float
    {
        return hrtime(true) / 1e9;
    }
}

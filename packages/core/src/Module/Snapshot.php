<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Module;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Http\ConcurrentClient;
use Psr\Cache\CacheItemInterface;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Contracts\Service\ResetInterface;

use function Symfony\Component\Clock\now;

/** @phpstan-type Record array{at: int, rows: array<string, mixed>, until: int, asked: int} */
#[AsEventListener(event: KernelEvents::TERMINATE, method: 'release', priority: self::LAST)]
#[AsEventListener(event: ConsoleEvents::TERMINATE, method: 'release', priority: self::LAST)]
final class Snapshot implements ResetInterface
{
    public const LIFETIME = 900;
    public const RESCAN = 'X-Rescan';
    private const KEPT = 31 * 86400;
    private const RETRY = 60;
    private const LAST = -1024;

    /** @var list<\Closure(): void> */
    private array $due = [];

    public function __construct(
        private readonly CacheItemPoolInterface $cache,
        private readonly ConcurrentClient $client,
    ) {
    }

    /** @return array{at: \DateTimeImmutable, rows: array<string, mixed>}|null */
    public function read(string $key): ?array
    {
        $held = $this->held($key);

        return true === ($held['fresh'] ?? null) ? ['at' => $held['at'], 'rows' => $held['rows']] : null;
    }

    /** @return array{at: \DateTimeImmutable, rows: array<string, mixed>, fresh: bool}|null of any age */
    public function held(string $key): ?array
    {
        $record = self::record($this->cache->getItem($key));
        $now = now();

        return null === $record ? null : [
            'at' => $now->setTimestamp($record['at']),
            'rows' => $record['rows'],
            'fresh' => $record['until'] > $now->getTimestamp(),
        ];
    }

    /** @param array<string, mixed> $rows */
    public function write(string $key, array $rows, int $lifetime = self::LIFETIME): \DateTimeImmutable
    {
        $taken = now();
        $at = $taken->getTimestamp();
        $this->keep($this->cache->getItem($key), ['at' => $at, 'rows' => $rows, 'until' => $at + $lifetime, 'asked' => 0]);

        return $taken;
    }

    // ACMS-CORE-1400
    /**
     * @template R of Refusal = never
     *
     * @param \Closure(): (array<string, mixed>|R) $asked
     *
     * @return array{at: \DateTimeImmutable, rows: array<string, mixed>}|R
     */
    public function answer(string $key, Request $request, \Closure $asked, int $lifetime = self::LIFETIME): array|Refusal
    {
        $held = $request->headers->has(self::RESCAN) ? null : $this->held($key);

        if (null === $held) {
            [$rows] = $this->client->ask([$asked]);

            return $rows instanceof Refusal ? $rows : ['at' => $this->write($key, $rows, $lifetime), 'rows' => $rows];
        }

        if (!$held['fresh']) {
            $this->renew([$key], static fn (): array => [$asked()], $lifetime);
        }

        return ['at' => $held['at'], 'rows' => $held['rows']];
    }

    // ACMS-CORE-1402
    /**
     * @template K of array-key
     *
     * @param array<K, string>                                                    $keys
     * @param \Closure(non-empty-list<K>): array<K, array<string, mixed>|Refusal> $asked the rows by the places of the keys still due
     */
    public function renew(array $keys, \Closure $asked, int $lifetime = self::LIFETIME): void
    {
        $this->due[] = function () use ($keys, $asked, $lifetime): void {
            $due = array_filter($keys, $this->begins(...));

            foreach ([] === $due ? [] : $asked(array_keys($due)) as $place => $rows) {
                if (!$rows instanceof Refusal) {
                    $this->write($due[$place], $rows, $lifetime);
                }
            }
        };
    }

    public function release(): void
    {
        $due = $this->due;
        $this->due = [];
        $this->client->ask($due);
    }

    public function reset(): void
    {
        $this->due = [];
    }

    private function begins(string $key): bool
    {
        $item = $this->cache->getItem($key);
        $record = self::record($item);
        $now = now()->getTimestamp();

        if (null === $record || max($record['until'], $record['asked']) > $now) {
            return false;
        }

        $this->keep($item, ['asked' => $now + self::RETRY] + $record);

        return true;
    }

    /** @param Record $record */
    private function keep(CacheItemInterface $item, array $record): void
    {
        $this->cache->save($item->set($record)->expiresAfter(max($record['until'], $record['at'] + self::KEPT) - now()->getTimestamp()));
    }

    /** @return Record|null */
    private static function record(CacheItemInterface $item): ?array
    {
        $held = $item->get();

        return \is_array($held) && \is_int($held['at'] ?? null) && \is_array($held['rows'] ?? null) && \is_int($held['until'] ?? null) && \is_int($held['asked'] ?? null)
            ? ['at' => $held['at'], 'rows' => $held['rows'], 'until' => $held['until'], 'asked' => $held['asked']]
            : null;
    }
}

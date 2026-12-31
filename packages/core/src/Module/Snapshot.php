<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Module;

use AdzerCMS\Contracts\Refusal;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\HttpFoundation\Request;

use function Symfony\Component\Clock\now;

final class Snapshot
{
    public const LIFETIME = 900;
    public const RESCAN = 'X-Rescan';

    public function __construct(private readonly CacheItemPoolInterface $cache)
    {
    }

    /** @return array{at: \DateTimeImmutable, rows: array<string, mixed>}|null */
    public function read(string $key): ?array
    {
        $held = $this->cache->getItem($key)->get();

        if (!\is_array($held) || !\is_int($held['at'] ?? null) || !\is_array($held['rows'] ?? null)) {
            return null;
        }

        return ['at' => now()->setTimestamp($held['at']), 'rows' => $held['rows']];
    }

    /** @param array<string, mixed> $rows */
    public function write(string $key, array $rows, int $lifetime = self::LIFETIME): \DateTimeImmutable
    {
        $taken = now();
        $item = $this->cache->getItem($key);
        $item->set(['at' => $taken->getTimestamp(), 'rows' => $rows])->expiresAfter($lifetime);
        $this->cache->save($item);

        return $taken;
    }

    // ACMS-CORE-1400
    /**
     * @param \Closure(): (array<string, mixed>|Refusal) $asked
     *
     * @return array<string, mixed>|Refusal|null null of a page whose fragment is to ask
     */
    public function answer(string $key, Request $request, \Closure $asked, int $lifetime = self::LIFETIME): array|Refusal|null
    {
        $held = $request->headers->has(self::RESCAN) ? null : $this->read($key);

        if (null !== $held || !$request->headers->has('HX-Request')) {
            return $held['rows'] ?? null;
        }

        $rows = $asked();

        if (\is_array($rows)) {
            $this->write($key, $rows, $lifetime);
        }

        return $rows;
    }
}

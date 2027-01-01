<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Timing;

use Symfony\Contracts\Service\ResetInterface;

// ACMS-CORE-1389
final class Timings implements ResetInterface
{
    private const MILLISECOND = 1_000_000;

    /** @var array<string, int> */
    private array $spent = [];

    /** @var array<int, string> */
    private array $open = [];

    private int $turned = 0;

    /**
     * @template T
     *
     * @param \Closure(): T $work
     *
     * @return T
     */
    public function measure(string $share, \Closure $work): mixed
    {
        $this->turn();
        $this->open[] = $share;
        $own = array_key_last($this->open);

        try {
            return $work();
        } finally {
            $this->turn();
            unset($this->open[$own]);
        }
    }

    /** @return array<string, float> milliseconds by share */
    public function shares(): array
    {
        return array_map(static fn (int $spent): float => $spent / self::MILLISECOND, $this->spent);
    }

    public function reset(): void
    {
        $this->spent = [];
    }

    private function turn(): void
    {
        $now = (int) hrtime(true);
        if ([] !== $this->open) {
            $share = $this->open[array_key_last($this->open)];
            $this->spent[$share] = ($this->spent[$share] ?? 0) + $now - $this->turned;
        }
        $this->turned = $now;
    }
}

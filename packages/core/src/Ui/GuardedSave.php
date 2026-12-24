<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Ui;

use AdzerCMS\Contracts\Refusal;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Lock\LockFactory;

final readonly class GuardedSave
{
    public function __construct(private EntityManagerInterface $em, private StaleGuard $guard, private LockFactory $locks)
    {
    }

    /**
     * @template T
     *
     * @param (\Closure(): ?Stored)|null $stored
     * @param \Closure(): T              $save
     * @param array<string, string|int>  $params
     *
     * @return T|Refusal
     */
    public function record(object $record, ?\Closure $stored, \Closure $save, ?string $route = null, array $params = []): mixed
    {
        return $this->guarded(function () use ($record, $stored): ?Stored {
            $this->em->refresh($record, LockMode::PESSIMISTIC_WRITE);

            return null === $stored ? null : $stored();
        }, $save, $route, $params);
    }

    /**
     * @template T
     *
     * @param \Closure(): Stored        $stored
     * @param \Closure(): T             $save
     * @param array<string, string|int> $params
     *
     * @return T|Refusal
     */
    public function named(string $name, \Closure $stored, \Closure $save, ?string $route = null, array $params = []): mixed
    {
        return $this->locked($name, fn (): mixed => $this->guarded($stored, $save, $route, $params));
    }

    /**
     * @template T
     *
     * @param \Closure(): (Stored|Refusal) $stored
     * @param \Closure(): T                $save
     * @param array<string, string|int>    $params
     *
     * @return T|Refusal
     */
    public function outside(string $name, \Closure $stored, \Closure $save, ?string $route = null, array $params = []): mixed
    {
        return $this->locked($name, function () use ($stored, $save, $route, $params): mixed {
            $current = $stored();
            if ($current instanceof Refusal) {
                return $current;
            }

            $refusal = $this->guard->refusal($current, $route, $params);
            if (null !== $refusal) {
                return $refusal;
            }

            $this->guard->pass($current);

            return $save();
        });
    }

    /**
     * @template T
     *
     * @param \Closure(): T $save
     *
     * @return T
     */
    private function locked(string $name, \Closure $save): mixed
    {
        $lock = $this->locks->createLock($name);
        $lock->acquire(true);

        try {
            return $save();
        } finally {
            $lock->release();
        }
    }

    /**
     * @template T
     *
     * @param \Closure(): ?Stored       $stored
     * @param \Closure(): T             $save
     * @param array<string, string|int> $params
     *
     * @return T|Refusal
     */
    private function guarded(\Closure $stored, \Closure $save, ?string $route, array $params): mixed
    {
        $connection = $this->em->getConnection();
        $connection->beginTransaction();
        $settled = false;

        try {
            $current = $stored();
            $outcome = (null === $current ? null : $this->guard->refusal($current, $route, $params)) ?? $save();
            if (self::refused($outcome)) {
                $connection->rollBack();
                $settled = true;

                return $outcome;
            }
            $this->em->flush();
            $connection->commit();
            $settled = true;
        } finally {
            if (!$settled) {
                $this->em->close();
                if ($connection->isTransactionActive()) {
                    $connection->rollBack();
                }
            }
        }

        if (null !== $current) {
            $this->guard->pass($current);
        }

        return $outcome;
    }

    private static function refused(mixed $outcome): bool
    {
        return $outcome instanceof Refusal || (\is_array($outcome) && array_any($outcome, self::refused(...)));
    }
}

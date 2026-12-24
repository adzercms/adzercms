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
     * @param (\Closure(): Stored)|null $stored
     * @param \Closure(): T             $save
     * @param array<string, string|int> $params
     *
     * @return T|Refusal
     */
    public function record(object $record, ?\Closure $stored, \Closure $save, ?string $route = null, array $params = []): mixed
    {
        return $this->em->wrapInTransaction(function () use ($record, $stored, $save, $route, $params): mixed {
            $this->em->refresh($record, LockMode::PESSIMISTIC_WRITE);

            return (null === $stored ? null : $this->guard->refusal($stored(), $route, $params)) ?? $save();
        });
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
        $lock = $this->locks->createLock($name);
        $lock->acquire(true);

        try {
            return $this->em->wrapInTransaction(fn (): mixed => $this->guard->refusal($stored(), $route, $params) ?? $save());
        } finally {
            $lock->release();
        }
    }
}

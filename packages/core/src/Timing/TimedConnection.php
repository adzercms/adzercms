<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Timing;

use Doctrine\DBAL\Driver\Connection;
use Doctrine\DBAL\Driver\Middleware\AbstractConnectionMiddleware;
use Doctrine\DBAL\Driver\Result;
use Doctrine\DBAL\Driver\Statement;

final class TimedConnection extends AbstractConnectionMiddleware
{
    public function __construct(Connection $connection, private readonly Timings $timings)
    {
        parent::__construct($connection);
    }

    public function prepare(string $sql): Statement
    {
        return new TimedStatement($this->timed(fn (): Statement => parent::prepare($sql)), $this->timings);
    }

    public function query(string $sql): Result
    {
        return $this->timed(fn (): Result => parent::query($sql));
    }

    public function exec(string $sql): int|string
    {
        return $this->timed(fn (): int|string => parent::exec($sql));
    }

    public function beginTransaction(): void
    {
        $this->timed(fn () => parent::beginTransaction());
    }

    public function commit(): void
    {
        $this->timed(fn () => parent::commit());
    }

    public function rollBack(): void
    {
        $this->timed(fn () => parent::rollBack());
    }

    /**
     * @template T
     *
     * @param \Closure(): T $work
     *
     * @return T
     */
    private function timed(\Closure $work): mixed
    {
        return $this->timings->measure(TimedQueries::SHARE, $work);
    }
}

<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests;

use Doctrine\DBAL\Driver\Middleware\AbstractConnectionMiddleware;
use Doctrine\DBAL\Driver\Result;
use Doctrine\DBAL\Driver\Statement;

final class RowLockConnection extends AbstractConnectionMiddleware
{
    private const LOCK = '~\bFOR (?:UPDATE|SHARE)\b|\bLOCK IN SHARE MODE\b~i';
    private const SAVEPOINT = '~^(?:(SAVEPOINT)|RELEASE SAVEPOINT|ROLLBACK TO SAVEPOINT)\b~i';

    private bool $enclosed = false;
    private int $savepoints = 0;

    public function prepare(string $sql): Statement
    {
        $this->guard($sql);

        return parent::prepare($sql);
    }

    public function query(string $sql): Result
    {
        $this->guard($sql);

        return parent::query($sql);
    }

    public function exec(string $sql): int|string
    {
        $this->guard($sql);
        $affected = parent::exec($sql);
        if (1 === preg_match(self::SAVEPOINT, $sql, $found)) {
            $this->savepoints += isset($found[1]) ? 1 : -1;
        }

        return $affected;
    }

    public function beginTransaction(): void
    {
        parent::beginTransaction();
        $this->enclosed = RowLocks::enclosing();
        $this->savepoints = 0;
    }

    public function commit(): void
    {
        parent::commit();
        $this->enclosed = false;
    }

    public function rollBack(): void
    {
        parent::rollBack();
        $this->enclosed = false;
    }

    private function guard(string $sql): void
    {
        if ($this->enclosed && 0 === $this->savepoints && 1 === preg_match(self::LOCK, $sql)) {
            throw new \LogicException('The code takes a row lock without a transaction of its own: only the transaction of the test is open, on a site this request fails with TransactionRequiredException. Wrap it in wrapInTransaction()');
        }
    }
}

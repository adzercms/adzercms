<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Middleware;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;

final class RowLocks implements Middleware
{
    private static bool $enclosing = false;

    public static function enclose(Connection $connection): void
    {
        self::$enclosing = true;
        try {
            $connection->beginTransaction();
        } finally {
            self::$enclosing = false;
        }
    }

    public static function enclosing(): bool
    {
        return self::$enclosing;
    }

    public function wrap(Driver $driver): Driver
    {
        return new class($driver) extends AbstractDriverMiddleware {
            public function connect(array $params): Driver\Connection
            {
                return new RowLockConnection(parent::connect($params));
            }
        };
    }
}

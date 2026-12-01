<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Schema;

use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Connection;
use Doctrine\DBAL\Driver\Middleware;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;

final class SqlMode implements Middleware
{
    public function wrap(Driver $driver): Driver
    {
        return new class($driver) extends AbstractDriverMiddleware {
            private const MODE = 'TRADITIONAL';

            public function connect(array $params): Connection
            {
                $connection = parent::connect($params);
                if ($this->getDatabasePlatform($connection) instanceof AbstractMySQLPlatform) {
                    $connection->exec('SET SESSION sql_mode = '.$connection->quote(self::MODE));
                }

                return $connection;
            }
        };
    }
}

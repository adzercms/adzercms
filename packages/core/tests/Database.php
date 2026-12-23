<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Schema\AbstractSchemaManager;
use Doctrine\DBAL\Schema\Name\UnqualifiedName;
use Doctrine\DBAL\Tools\DsnParser;

/** @phpstan-import-type Params from DriverManager */
final class Database
{
    public const LISTED = 'TEST_DATABASES';

    private const LOCK = 'adzercms_tests';
    private const LOCK_WAIT_SECONDS = 3600;
    private const LOCK_HOLD_SECONDS = 28800;
    private const SCHEMES = ['mysql' => 'pdo_mysql', 'mariadb' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql', 'pgsql' => 'pdo_pgsql'];

    private static ?Connection $held = null;

    /** @return list<string> */
    public static function listed(string $default): array
    {
        $listed = $_SERVER[self::LISTED] ?? $_ENV[self::LISTED] ?? $default;

        return preg_split('~\s+~', (string) $listed, flags: \PREG_SPLIT_NO_EMPTY) ?: [];
    }

    public static function ofLane(string $url, int $lane): string
    {
        return 0 === $lane ? $url : preg_replace('~^[\w-]+://[^?\#]*/[^/?\#]+~', '$0_'.$lane, $url) ?? $url;
    }

    /** @return Params */
    public static function parameters(string $url): array
    {
        return (new DsnParser(self::SCHEMES))->parse($url);
    }

    /** @param Params $params */
    public static function create(array $params): void
    {
        self::served($params, static function (AbstractSchemaManager $schemas, string $name, string $quoted): void {
            $names = array_map(static fn (UnqualifiedName $known): string => $known->getIdentifier()->getValue(), $schemas->introspectDatabaseNames());
            if (!\in_array($name, $names, true)) {
                $schemas->createDatabase($quoted);
            }
        });
    }

    /** @param Params $params */
    public static function drop(array $params): void
    {
        self::served($params, static fn (AbstractSchemaManager $schemas, string $name, string $quoted) => $schemas->dropDatabase($quoted));
    }

    public static function hold(Connection $tested): void
    {
        $params = $tested->getParams();
        unset($params['wrapperClass']);
        if (self::$held?->getParams() === $params) {
            return;
        }
        self::$held?->close();
        self::$held = null;
        self::create($params);

        $connection = DriverManager::getConnection($params);
        if (self::postgresql($params)) {
            $connection->executeStatement('SELECT pg_advisory_lock(hashtext(?))', [self::LOCK]);
        } else {
            $connection->executeStatement('SET SESSION wait_timeout = '.self::LOCK_HOLD_SECONDS);
            $lock = self::LOCK.'_'.hash('xxh64', (string) $connection->getDatabase());
            do {
                $taken = $connection->fetchOne('SELECT GET_LOCK(?, ?)', [$lock, self::LOCK_WAIT_SECONDS]) ?? throw new \RuntimeException('test run did not take the database: it is shared by all suites');
            } while (1 !== (int) $taken);
        }
        self::$held = $connection;
    }

    /**
     * @param Params                                                                  $params
     * @param \Closure(AbstractSchemaManager<AbstractPlatform>, string, string): void $use
     */
    private static function served(array $params, \Closure $use): void
    {
        $name = $params['dbname'] ?? throw new \LogicException('address of the test database has no database name');
        unset($params['wrapperClass']);
        $params['dbname'] = self::postgresql($params) ? 'postgres' : 'information_schema';
        $server = DriverManager::getConnection($params);
        try {
            $use($server->createSchemaManager(), $name, $server->getDatabasePlatform()->quoteSingleIdentifier($name));
        } finally {
            $server->close();
        }
    }

    /** @param Params $params */
    private static function postgresql(array $params): bool
    {
        return str_contains($params['driver'] ?? '', 'pgsql');
    }
}

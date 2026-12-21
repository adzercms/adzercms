<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Schema;

use AdzerCMS\Core\Build\Builds;
use AdzerCMS\Core\Kernel;
use AdzerCMS\Core\Schema\MigrationOrder;
use AdzerCMS\Core\Tests\SchemaTestCase;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\DependencyFactory;
use Doctrine\Migrations\Metadata\Storage\TableMetadataStorageConfiguration;
use Doctrine\Migrations\Version\Direction;
use Doctrine\Migrations\Version\ExecutionResult;
use Doctrine\Migrations\Version\Version;
use Doctrine\ORM\Mapping\FieldMapping;
use Doctrine\ORM\Mapping\JoinColumnMapping;
use Doctrine\ORM\Mapping\ToOneOwningSideMapping;
use Doctrine\ORM\Tools\SchemaTool;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;

final class MigrationsTest extends SchemaTestCase
{
    #[Group('ACMS-CORE-0011')]
    #[Group('ACMS-CORE-0035')]
    #[Group('ACMS-CORE-0156')]
    public function testMigrationsOnEmptyDatabaseBuildSchemaOfMetadata(): void
    {
        $ledger = self::ledger();
        $difference = array_values(array_filter(
            (new SchemaTool($this->em))->getUpdateSchemaSql($this->em->getMetadataFactory()->getAllMetadata()),
            static fn (string $sql): bool => !str_contains($sql, $ledger),
        ));

        self::assertSame([], $difference, 'migrations diverge from entity metadata');
        self::assertSame(
            [],
            array_values(array_diff(self::foreignCollations($this->em->getConnection()), $this->jsonColumns())),
            'tables and string columns take the database collation',
        );
    }

    #[Group('ACMS-CORE-1035')]
    #[Group('ACMS-CORE-1036')]
    public function testStringEqualityTellsApartLettersDifferingByDiacriticAfterMigrationOverForeignCollation(): void
    {
        $connection = $this->em->getConnection();
        $connection->rollBack();
        if ($connection->getDatabasePlatform() instanceof AbstractMySQLPlatform) {
            try {
                $connection->executeStatement('ALTER DATABASE CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci');
                $connection->executeStatement('ALTER TABLE setting CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci');
                $migrate = self::command('doctrine:migrations:migrate');
                $migrate->execute([], ['interactive' => false]);
                self::assertSame(Command::SUCCESS, $migrate->getStatusCode(), $migrate->getDisplay());
            } finally {
                self::remigrate();
            }
        }
        $connection->beginTransaction();

        $connection->insert('setting', ['name' => 'ёлка', 'value' => 'yo']);
        $connection->insert('setting', ['name' => 'елка', 'value' => 'ye']);

        self::assertSame(['ye'], $connection->fetchFirstColumn('SELECT value FROM setting WHERE name = ?', ['елка']), 'equality tells «е» from «ё»');
    }

    #[Group('ACMS-CORE-1183')]
    public function testSwitchOfBuildMigratesDatabaseInItsOwnProcess(): void
    {
        $connection = $this->em->getConnection();
        $connection->rollBack();
        $cache = sys_get_temp_dir().'/adzercms-switch-'.bin2hex(random_bytes(4));
        $_SERVER['APP_BUILD_DIR'] = $_SERVER['APP_CACHE_DIR'] = $cache;
        $_SERVER[Builds::ENV] = 'b1';
        try {
            (new SchemaTool($this->em))->dropDatabase();
            $kernel = self::createKernel(['debug' => false]);
            self::assertInstanceOf(Kernel::class, $kernel);
            $switch = new CommandTester((new Application($kernel))->find('adzercms:cache'));
            $switch->execute(['--migrate' => true], ['interactive' => false]);

            self::assertSame(Command::SUCCESS, $switch->getStatusCode(), $switch->getDisplay());
            self::assertTrue($connection->createSchemaManager()->tablesExist(['setting', self::ledger()]), 'the switch migrated the database');
            self::assertSame('b1', $kernel->builds()->current());
        } finally {
            unset($_SERVER['APP_BUILD_DIR'], $_SERVER['APP_CACHE_DIR'], $_SERVER[Builds::ENV]);
            (new Filesystem())->remove($cache);
            self::remigrate();
        }
        $connection->beginTransaction();
    }

    #[Group('ACMS-CORE-0013')]
    public function testMigrationsOfSetsGoInOrderOfVersionDate(): void
    {
        $order = self::service(DependencyFactory::class, 'doctrine.migrations.dependency_factory')->getVersionComparator();

        self::assertLessThan(0, $order->compare(
            new Version('AdzerCMS\Zeta\Migrations\Version20260101000000'),
            new Version('AdzerCMS\Alpha\Migrations\Version20260201000000'),
        ));
    }

    #[Group('ACMS-CORE-0013')]
    #[DataProvider('moves')]
    public function testMarkOfMovedMigrationGoesToItsVersionInAnotherSet(bool $markedInNewSet): void
    {
        $dependencies = self::service(DependencyFactory::class, 'doctrine.migrations.dependency_factory');
        $storage = $dependencies->getMetadataStorage();
        $version = $dependencies->getMigrationRepository()->getMigrations()->getItems()[0]->getVersion();
        $applied = $storage->getExecutedMigrations()->getMigration($version);
        $old = new Version('Acme\Renamed\Migrations\Version'.MigrationOrder::moment($version));
        $storage->complete(new ExecutionResult($old, Direction::UP, $applied->getExecutedAt()));
        if (!$markedInNewSet) {
            $storage->complete(new ExecutionResult($version, Direction::DOWN));
        }

        $storage->ensureInitialized();

        $marks = $storage->getExecutedMigrations();
        self::assertFalse($marks->hasMigration($old), 'the mark of the old set is gone');
        self::assertEquals($applied->getExecutedAt(), $marks->getMigration($version)->getExecutedAt(), 'the migration keeps its execution date');
    }

    /** @return iterable<string, array{bool}> */
    public static function moves(): iterable
    {
        yield 'mark of the old set only' => [false];
        yield 'marks of both sets' => [true];
    }

    #[Group('ACMS-CORE-0034')]
    public function testTablesAndColumnsGoUnquotedIntoStatements(): void
    {
        $connection = $this->em->getConnection();
        $refused = [];
        foreach ($this->em->getMetadataFactory()->getAllMetadata() as $metadata) {
            if ($metadata->isMappedSuperclass) {
                continue;
            }

            $columns = array_values(array_map(static fn (FieldMapping $field): string => $field->columnName,
                array_filter($metadata->fieldMappings, static fn (FieldMapping $field): bool => null === $field->inherited)));
            foreach ($metadata->associationMappings as $association) {
                if ($association instanceof ToOneOwningSideMapping && null === $association->inherited) {
                    array_push($columns, ...array_map(static fn (JoinColumnMapping $join): string => $join->name, $association->joinColumns));
                }
            }

            foreach ($columns as $column) {
                $connection->beginTransaction();
                try {
                    $connection->executeQuery(\sprintf('SELECT %s FROM %s WHERE 1 = 0', $column, $metadata->getTableName()));
                } catch (DriverException) {
                    $refused[] = $metadata->getTableName().'.'.$column;
                } finally {
                    $connection->rollBack();
                }
            }
        }

        self::assertSame([], $refused, 'an insert does not quote names: a table or column takes a reserved word of the database');
    }

    private static function ledger(): string
    {
        $storage = self::service(DependencyFactory::class, 'doctrine.migrations.dependency_factory')
            ->getConfiguration()
            ->getMetadataStorageConfiguration();

        return $storage instanceof TableMetadataStorageConfiguration
            ? $storage->getTableName()
            : self::fail('migration ledger is not a database table');
    }

    /** @return list<string> */
    private function jsonColumns(): array
    {
        $columns = [];
        foreach ($this->em->getMetadataFactory()->getAllMetadata() as $metadata) {
            foreach ($metadata->fieldMappings as $field) {
                if (Types::JSON === $field->type) {
                    $columns[] = $metadata->getTableName().'.'.$field->columnName;
                }
            }
        }

        return $columns;
    }

    /** @return list<mixed> */
    private static function foreignCollations(Connection $connection): array
    {
        if ($connection->getDatabasePlatform() instanceof AbstractMySQLPlatform) {
            return $connection->fetchFirstColumn(
                'SELECT t.table_name FROM information_schema.tables t'
                .' JOIN information_schema.schemata s ON s.schema_name = t.table_schema'
                .' WHERE t.table_schema = DATABASE() AND t.table_collation <> s.default_collation_name'
                .' UNION SELECT CONCAT(c.table_name, \'.\', c.column_name) FROM information_schema.columns c'
                .' JOIN information_schema.schemata s ON s.schema_name = c.table_schema'
                .' WHERE c.table_schema = DATABASE() AND c.collation_name <> s.default_collation_name',
            );
        }

        return $connection->fetchFirstColumn(
            'SELECT table_name || \'.\' || column_name FROM information_schema.columns'
            .' WHERE table_schema = current_schema() AND collation_name IS NOT NULL',
        );
    }
}

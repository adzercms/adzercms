<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Schema;

use Doctrine\Migrations\DependencyFactory;
use Doctrine\Migrations\Metadata\ExecutedMigrationsList;
use Doctrine\Migrations\Metadata\Storage\MetadataStorage;
use Doctrine\Migrations\Metadata\Storage\TableMetadataStorage;
use Doctrine\Migrations\MigrationsRepository;
use Doctrine\Migrations\Query\Query;
use Doctrine\Migrations\Version\Direction;
use Doctrine\Migrations\Version\ExecutionResult;
use Doctrine\Migrations\Version\Version;

final readonly class MigrationMarks implements MetadataStorage
{
    /** @param array<string, list<string>> $receivers */
    public function __construct(
        private MetadataStorage $storage,
        private MigrationsRepository $migrations,
        private DatabaseCollation $collation,
        private array $receivers,
    ) {
    }

    /**
     * @param array<string, list<string>> $receivers
     *
     * @return \Closure(DependencyFactory): self
     */
    public static function factory(array $receivers): \Closure
    {
        return static fn (DependencyFactory $dependencies): self => new self(new TableMetadataStorage(
            $dependencies->getConnection(),
            $dependencies->getVersionComparator(),
            $dependencies->getConfiguration()->getMetadataStorageConfiguration(),
            $dependencies->getMigrationRepository(),
        ), $dependencies->getMigrationRepository(), new DatabaseCollation($dependencies->getConnection()), $receivers);
    }

    public function ensureInitialized(): void
    {
        $this->collation->ensure();
        $this->storage->ensureInitialized();

        $available = $this->migrations->getMigrations();
        $executed = $this->storage->getExecutedMigrations();
        foreach ($executed->getItems() as $mark) {
            $migration = (string) $mark->getVersion();
            $set = substr($migration, 0, (int) strrpos($migration, '\\'));
            $moved = array_find(
                array_map(static fn (string $receiver): Version => new Version($receiver.substr($migration, \strlen($set))), $this->receivers[$set] ?? []),
                static fn (Version $version): bool => $available->hasMigration($version),
            );
            if (null === $moved || $available->hasMigration($mark->getVersion())) {
                continue;
            }

            if (!$executed->hasMigration($moved)) {
                $this->storage->complete(self::moved($moved, $mark->getExecutedAt(), $mark->getExecutionTime()));
            }
            $this->storage->complete(new ExecutionResult($mark->getVersion(), Direction::DOWN));
        }
    }

    public function getExecutedMigrations(): ExecutedMigrationsList
    {
        return $this->storage->getExecutedMigrations();
    }

    public function complete(ExecutionResult $result): void
    {
        $this->storage->complete($result);
    }

    public function reset(): void
    {
        $this->storage->reset();
    }

    /** @return iterable<Query> */
    public function getSql(ExecutionResult $result): iterable
    {
        return $this->storage->getSql($result);
    }

    private static function moved(Version $version, ?\DateTimeImmutable $executedAt, ?float $time): ExecutionResult
    {
        $result = new ExecutionResult($version, Direction::UP, $executedAt);
        if (null !== $time) {
            $result->setTime($time);
        }

        return $result;
    }
}

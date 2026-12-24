<?php

declare(strict_types=1);

namespace AdzerCMS\BuilderProjects\Tests;

use AdzerCMS\Core\Tests\SchemaTestCase;
use Doctrine\Migrations\DependencyFactory;
use Doctrine\Migrations\Version\Direction;
use Doctrine\Migrations\Version\ExecutionResult;
use Doctrine\Migrations\Version\Version;
use PHPUnit\Framework\Attributes\Group;

final class MoveTest extends SchemaTestCase
{
    #[Group('ACMS-CORE-1334')]
    public function testMigrationsOfProjectsAppliedInTheSetOfTheBuilderStayApplied(): void
    {
        $storage = self::service(DependencyFactory::class, 'doctrine.migrations.dependency_factory')->getMetadataStorage();
        $moved = new Version('AdzerCMS\BuilderProjects\Migrations\Version20261120200000');
        $former = new Version('AdzerCMS\Builder\Migrations\Version20261120200000');
        $storage->complete(new ExecutionResult($moved, Direction::DOWN));
        $storage->complete(new ExecutionResult($former, Direction::UP));

        $storage->ensureInitialized();

        $marks = $storage->getExecutedMigrations();
        self::assertSame([true, false], [$marks->hasMigration($moved), $marks->hasMigration($former)]);
    }
}

<?php

declare(strict_types=1);

namespace AdzerCMS\Admin\Tests;

use AdzerCMS\Admin\LiveModules;
use AdzerCMS\Core\Entity\ModuleOperation;
use AdzerCMS\Core\Module\ModuleAction;
use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\Realtime\Tests\Heralded;
use PHPUnit\Framework\Attributes\Group;

final class LiveModulesTest extends SchemaTestCase
{
    use Heralded;

    protected function setUp(): void
    {
        parent::setUp();
        $this->herald(new LiveModules());
    }

    #[Group('ACMS-CORE-0980')]
    #[Group('ACMS-UI-0062')]
    #[Group('ACMS-UI-0137')]
    #[Group('ACMS-US-0004')]
    public function testOperationStateReachesStaffChannelOnly(): void
    {
        $staff = [['staff:localhost']];
        $operation = new ModuleOperation('acme/shop', ModuleAction::Install);
        $this->em->persist($operation);
        $this->em->flush();
        self::assertSame($staff, $this->released(), 'a filed operation goes to the operators: it has no owner');

        $operation->start();
        $this->em->flush();
        self::assertSame($staff, $this->released(), 'the running operation shows its progress in the row');

        $operation->finish(null);
        $this->em->flush();
        self::assertSame($staff, $this->released());
    }
}

<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Schema;

use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\SchemaTestCase;
use Doctrine\DBAL\LockMode;

final class RowLocksTest extends SchemaTestCase
{
    use Accounts;

    public function testLockWithoutATransactionOfTheCodeIsRefusedInsideTheTransactionOfTheTest(): void
    {
        $user = $this->record('79990000071');
        $lock = fn () => $this->em->refresh($user, LockMode::PESSIMISTIC_WRITE);
        $this->em->wrapInTransaction($lock);

        $this->expectException(\LogicException::class);
        $lock();
    }
}

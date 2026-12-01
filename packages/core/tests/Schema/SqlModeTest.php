<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Schema;

use AdzerCMS\Core\Entity\Setting;
use AdzerCMS\Core\Tests\SchemaTestCase;
use Doctrine\DBAL\Exception\DriverException;
use PHPUnit\Framework\Attributes\Group;

final class SqlModeTest extends SchemaTestCase
{
    #[Group('ACMS-CORE-1214')]
    public function testValueLongerThanItsColumnIsRefused(): void
    {
        $length = $this->em->getClassMetadata(Setting::class)->getFieldMapping('name')->length ?? self::fail('the setting name has a length');

        $this->expectException(DriverException::class);
        $this->em->getConnection()->insert(Setting::TABLE, ['name' => str_repeat('a', $length + 1), 'value' => '']);
    }
}

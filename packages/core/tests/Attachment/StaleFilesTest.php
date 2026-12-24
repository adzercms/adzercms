<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Attachment;

use AdzerCMS\Core\Account\Avatars;
use AdzerCMS\Core\Attachment\StaleFiles;
use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\Pictures;
use AdzerCMS\Core\Tests\SchemaTestCase;
use PHPUnit\Framework\Attributes\Group;

final class StaleFilesTest extends SchemaTestCase
{
    use Accounts;
    use Pictures;

    #[Group('ACMS-CORE-1299')]
    public function testFileLeavesOnlyWithTheCommittedEdit(): void
    {
        $user = $this->record('79990000002');
        $avatar = $this->avatar($user);
        $this->em->flush();
        $avatars = self::service(Avatars::class);
        $files = self::service(StaleFiles::class);

        $this->em->getConnection()->beginTransaction();
        $user->setAvatar(null);
        $this->em->flush();
        self::assertNotNull($avatars->path($avatar), 'an open transaction keeps the file');
        $this->em->getConnection()->rollBack();
        $files->release();
        self::assertNotNull($avatars->path($avatar), 'the record of a rolled back edit keeps its file');

        $this->reread($user)->setAvatar(null);
        $this->em->flush();
        $files->release();
        self::assertNull($avatars->path($avatar));
    }
}

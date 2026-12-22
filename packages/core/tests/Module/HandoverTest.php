<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Module;

use AdzerCMS\Core\Tests\Container;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

final class HandoverTest extends KernelTestCase
{
    use Container;

    #[Group('ACMS-CORE-1253')]
    public function testComposerCommandAndRestOfOperationReplaceConsoleUnderItsLocks(): void
    {
        $files = new Filesystem();
        $root = sys_get_temp_dir().'/adzercms-handover-'.bin2hex(random_bytes(4));
        $files->mkdir($root.'/var/lock');
        $files->symlink(__DIR__.'/Fixture/entry', $root.'/bin/php');

        try {
            $handed = new Process([\PHP_BINARY, __DIR__.'/Fixture/hand.php', self::parameter('kernel.project_dir'), $root]);
            $process = explode("\n", trim($handed->mustRun()->getOutput()));

            self::assertSame([$process[0], 'held', 'granted', 'bin/console', 'adzercms:modules', '--resume=7', '--committed=tree', '--code=3'], \array_slice($process, 1));
            self::assertSame("composed\n", file_get_contents($root.'/var/stage.log'));
        } finally {
            $files->remove($root);
        }
    }
}

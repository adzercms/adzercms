<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Module;

use AdzerCMS\Core\Tests\Container;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

final class HandoverTest extends KernelTestCase
{
    use Container;

    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir().'/adzercms-handover-'.bin2hex(random_bytes(4));
        (new Filesystem())->mkdir($this->root.'/var/lock');
        (new Filesystem())->symlink(__DIR__.'/Fixture/entry', $this->root.'/bin/php');
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->root);
        parent::tearDown();
    }

    #[Group('ACMS-CORE-1253')]
    public function testComposerCommandAndRestOfOperationReplaceConsoleUnderItsLocks(): void
    {
        self::assertSame(['held', 'granted', 'bin/console', 'adzercms:modules', '--resume=7', '--committed=tree', '--code=3'], $this->replaced('compose'));
        self::assertSame("composed\n", file_get_contents($this->root.'/var/stage.log'));
    }

    #[DataProvider('outcomes')]
    #[Group('ACMS-CORE-1277')]
    public function testOutcomeIsRecordedByConsoleStartedAfterTransfer(string $step, ?string $refusal): void
    {
        $file = $this->root.'/var/refusal.log';

        self::assertSame(['held', '', 'bin/console', 'adzercms:modules', '--finished=7', '--refusal='.(null === $refusal ? '' : $file)], $this->replaced($step));
        self::assertSame($refusal, is_file($file) ? file_get_contents($file) : null);
    }

    /** @return iterable<string, array{string, ?string}> */
    public static function outcomes(): iterable
    {
        yield 'done' => ['done', null];
        yield 'refused' => ['refused', 'composer refused'];
    }

    /** @return list<string> */
    private function replaced(string $step): array
    {
        $handed = new Process([\PHP_BINARY, __DIR__.'/Fixture/hand.php', self::parameter('kernel.project_dir'), $this->root, $step], env: ['COMPOSER_AUTH' => false]);
        [$console, $program, $replaced] = explode("\n", trim($handed->mustRun()->getOutput()), 3);
        self::assertSame($console, $program);

        return explode("\n", $replaced);
    }
}

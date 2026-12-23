<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Build;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

final class ServeTest extends TestCase
{
    private const SCRIPT = __DIR__.'/../../bin/adzercms-serve';

    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir().'/adzercms-serve-'.bin2hex(random_bytes(4));
        (new Filesystem())->symlink(__DIR__.'/Fixture/trusted', $this->root.'/bin/php');
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->root);
    }

    /** @return iterable<string, array{string|false, string}> */
    public static function hosts(): iterable
    {
        yield 'address of the server' => [false, '^127\.0\.0\.1$'];
        yield 'names given by the call' => ['^phone\.test$', '^phone\.test$'];
    }

    #[DataProvider('hosts')]
    #[Group('ACMS-CORE-1187')]
    #[Group('ACMS-CORE-1285')]
    public function testServerIsOpenByTheAddressItListensOn(string|false $given, string $trusted): void
    {
        $served = new Process([self::SCRIPT, '127.0.0.1:8080'], $this->root, ['SYMFONY_TRUSTED_HOSTS' => $given]);

        self::assertSame($trusted, $served->mustRun()->getOutput());
    }
}

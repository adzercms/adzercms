<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Session;

use AdzerCMS\Core\Session\FileSessions;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class FileSessionsTest extends TestCase
{
    private const ID = 'k3v9q0m2h7x1c5b8n4z6';

    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/adzercms-sessions-'.bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->directory);
    }

    #[Group('ACMS-CORE-1388')]
    public function testRequestsBesideEachOtherWriteOnlyWhatTheyChange(): void
    {
        self::assertTrue($this->opened()->write(self::ID, 'operator as a client'));
        [$slow, $exit] = [$this->opened(), $this->opened()];

        self::assertSame(['operator as a client', 'operator as a client'], [$slow->read(self::ID), $exit->read(self::ID)], 'a request does not wait for the one beside it');
        self::assertTrue($exit->write(self::ID, 'operator'));
        self::assertTrue($slow->updateTimestamp(self::ID, 'operator as a client'));

        self::assertSame('operator', $this->opened()->read(self::ID));
    }

    #[Group('ACMS-CORE-1388')]
    public function testSessionEndedDuringARequestStaysEnded(): void
    {
        $this->opened()->write(self::ID, 'client');
        $slow = $this->opened();
        $slow->read(self::ID);

        self::assertTrue($this->opened()->destroy(self::ID));
        self::assertTrue($slow->write(self::ID, 'client with a cart'));
        self::assertTrue($slow->updateTimestamp(self::ID, 'client'));

        self::assertSame('', $this->opened()->read(self::ID));
    }

    #[Group('ACMS-CORE-0081')]
    public function testSessionLivesItsTermFromTheLastRequest(): void
    {
        $sessions = $this->opened();
        foreach (['idle', 'active'] as $id) {
            $sessions->write($id, 'client');
            touch($this->directory.'/sess_'.$id, time() - 100);
        }
        $sessions->updateTimestamp('active', 'client');

        self::assertSame(1, $sessions->gc(50));
        self::assertSame(['', 'client'], [$this->opened()->read('idle'), $this->opened()->read('active')]);
    }

    #[Group('ACMS-CORE-1388')]
    public function testKeyOfASessionNamesNoOtherFile(): void
    {
        (new Filesystem())->dumpFile($this->directory.'/secret', 'kept');
        $sessions = $this->opened();

        self::assertSame('', $sessions->read('x/../../'.basename($this->directory).'/secret'));
        self::assertFalse($sessions->write('../secret', 'planted'));
        self::assertStringEqualsFile($this->directory.'/secret', 'kept');
    }

    private function opened(): FileSessions
    {
        $sessions = FileSessions::handler(FileSessions::SCHEME.$this->directory);
        self::assertInstanceOf(FileSessions::class, $sessions);
        $sessions->open('', 'PHPSESSID');

        return $sessions;
    }
}

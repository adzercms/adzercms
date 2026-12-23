<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Attachment;

use AdzerCMS\Core\Attachment\AttachmentRecord;
use AdzerCMS\Core\Attachment\Attachments;
use AdzerCMS\Core\Entity\StoredFile;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Request;

final class AttachmentsTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/adzercms-attachments-'.bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->directory);
    }

    #[Group('ACMS-CORE-0979')]
    #[Group('ACMS-CORE-0983')]
    public function testPublicAttachmentIsCachedForeverUnderItsOwnType(): void
    {
        $record = new class implements AttachmentRecord {
            public static function folder(): string
            {
                return 'clips';
            }

            public function getFile(): StoredFile
            {
                return new StoredFile('clip.mp4', 'stored.mp4', 'video/mp4', 5);
            }
        };
        (new Filesystem())->dumpFile($this->directory.'/clips/stored.mp4', 'video');
        $attachments = new Attachments($this->directory);

        $first = $attachments->immutable($record, new Request());
        $again = $attachments->immutable($record, new Request(server: ['HTTP_IF_NONE_MATCH' => (string) $first->getEtag()]));

        self::assertTrue($first->headers->hasCacheControlDirective('immutable'));
        self::assertSame(['video/mp4', 'nosniff'], [$first->headers->get('Content-Type'), $first->headers->get('X-Content-Type-Options')]);
        self::assertSame(304, $again->getStatusCode());
        self::assertFalse($attachments->response($record)->headers->hasCacheControlDirective('immutable'), 'an attachment of a private owner stays out of shared caches');
    }
}

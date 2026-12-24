<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Tests\Fixture;

use AdzerCMS\Core\Attachment\AttachmentRecord;
use AdzerCMS\Core\Entity\StoredFile;

final readonly class Manual implements AttachmentRecord
{
    public function __construct(private StoredFile $file)
    {
    }

    public static function folder(): string
    {
        return 'manuals';
    }

    public function getFile(): StoredFile
    {
        return $this->file;
    }
}

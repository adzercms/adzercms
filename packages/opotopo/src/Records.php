<?php

declare(strict_types=1);

namespace AdzerCMS\Opotopo;

use AdzerCMS\Core\Attachment\AttachmentRecord;
use AdzerCMS\Core\Attachment\Attachments;
use Opotopo\SellerApi\Catalog\ItemRecord;
use Opotopo\SellerApi\Files\FileSource;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class Records
{
    public function __construct(
        #[Autowire('%adzercms.files_dir%')]
        private string $root,
    ) {
    }

    /** @param array<string, mixed> $values */
    public function record(string $key, array $values): ItemRecord
    {
        return new Record($key, $values, $this->root);
    }

    public function attachment(AttachmentRecord $attachment): FileSource
    {
        return new LocalFile($this->root, Attachments::relative($attachment), $attachment->getFile()->getName());
    }
}

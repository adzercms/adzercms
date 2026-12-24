<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Attachment;

final readonly class FileGone
{
    public function __construct(public string $place, public string $name)
    {
    }
}

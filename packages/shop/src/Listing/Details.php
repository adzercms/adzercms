<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Listing;

use AdzerCMS\Core\Attachment\AttachmentRecord;

final readonly class Details
{
    /**
     * @param array<array-key, bool|float|string>      $attributes
     * @param array<array-key, list<AttachmentRecord>> $files
     */
    public function __construct(public array $attributes = [], public array $files = [], public ?Model3d $model = null)
    {
    }

    public function with(self $junior): self
    {
        return new self($this->attributes + $junior->attributes, $this->files + $junior->files, $this->model ?? $junior->model);
    }
}

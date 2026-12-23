<?php

declare(strict_types=1);

namespace AdzerCMS\Builder;

use AdzerCMS\Builder\Repository\SavedBlockRepository;
use AdzerCMS\Pages\PhotoAlbum;
use AdzerCMS\Pages\PictureHolder;

final readonly class SitePictures implements PictureHolder
{
    public function __construct(private SavedBlockRepository $saved)
    {
    }

    public function pictures(): array
    {
        return PhotoAlbum::blocks($this->saved->onSite());
    }
}

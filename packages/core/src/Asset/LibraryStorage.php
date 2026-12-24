<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Asset;

use Symfony\Component\AssetMapper\ImportMap\ImportMapEntry;
use Symfony\Component\AssetMapper\ImportMap\RemotePackageStorage;

final class LibraryStorage extends RemotePackageStorage
{
    /** @param array<string, list<string>> $files */
    public function __construct(string $vendorDir, private readonly array $files)
    {
        parent::__construct($vendorDir);
    }

    public function isDownloaded(ImportMapEntry $entry): bool
    {
        return parent::isDownloaded($entry)
            && array_all($this->files[$entry->importName] ?? [], fn (string $file): bool => $this->isExtraFileDownloaded($entry, $file));
    }
}

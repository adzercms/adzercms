<?php

declare(strict_types=1);

namespace AdzerCMS\Organizations;

use AdzerCMS\Core\Module\Switches;
use AdzerCMS\Organizations\Entity\Requisites;

final readonly class Directory
{
    public function __construct(private Switches $switches)
    {
    }

    public function enabled(): bool
    {
        return null !== $this->switches->first(DirectoryService::class);
    }

    public function party(string $inn): ?Requisites
    {
        $first = $this->switches->first(DirectoryService::class);

        return null === $first ? null : $first[0]->party($first[1], $inn);
    }

    public function bank(string $bik): ?Requisites
    {
        $first = $this->switches->first(DirectoryService::class);

        return null === $first ? null : $first[0]->bank($first[1], $bik);
    }
}

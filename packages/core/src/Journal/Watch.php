<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Journal;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag]
interface Watch
{
    /** @return list<Suspicion> */
    public function suspicions(\DateTimeImmutable $since): array;
}

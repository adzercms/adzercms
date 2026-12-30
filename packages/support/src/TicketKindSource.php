<?php

declare(strict_types=1);

namespace AdzerCMS\Support;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag]
interface TicketKindSource
{
    /** @return list<TicketKind> */
    public function kinds(): array;
}

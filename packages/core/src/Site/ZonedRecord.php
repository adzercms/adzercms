<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Site;

interface ZonedRecord
{
    public function getZone(): ?string;
}

<?php

declare(strict_types=1);

namespace AdzerCMS\Contracts\Notice;

interface Advertising extends Event
{
    public function advertising(): bool;
}

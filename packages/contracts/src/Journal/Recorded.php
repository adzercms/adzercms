<?php

declare(strict_types=1);

namespace AdzerCMS\Contracts\Journal;

interface Recorded
{
    public function journalName(): string;
}

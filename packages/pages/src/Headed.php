<?php

declare(strict_types=1);

namespace AdzerCMS\Pages;

interface Headed
{
    /** @param array<string, string> $values */
    public function headed(array $values): bool;
}

<?php

declare(strict_types=1);

namespace AdzerCMS\Contracts\Ui;

interface PageEditor
{
    /** @param array<string, string> $parameters */
    public function address(string $route, array $parameters): ?string;
}

<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Notice;

final readonly class Secret
{
    public function __construct(#[\SensitiveParameter] public string $value)
    {
    }
}

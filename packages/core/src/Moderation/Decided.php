<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Moderation;

final readonly class Decided
{
    public function __construct(public Moderated $subject)
    {
    }
}

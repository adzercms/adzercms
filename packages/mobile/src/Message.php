<?php

declare(strict_types=1);

namespace AdzerCMS\Mobile;

final readonly class Message
{
    /** @param array<string, scalar> $data */
    public function __construct(public string $title, public string $body = '', public array $data = [])
    {
    }
}

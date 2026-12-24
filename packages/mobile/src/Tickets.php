<?php

declare(strict_types=1);

namespace AdzerCMS\Mobile;

final readonly class Tickets
{
    /**
     * @param array<string, string> $receipts
     * @param list<string>          $gone
     * @param array<string, string> $refusals
     */
    public function __construct(public array $receipts = [], public array $gone = [], public array $refusals = [])
    {
    }
}

<?php

declare(strict_types=1);

namespace AdzerCMS\Mobile;

final readonly class Receipts
{
    /**
     * @param list<string>          $delivered
     * @param list<string>          $gone
     * @param array<string, string> $refusals
     */
    public function __construct(public array $delivered = [], public array $gone = [], public array $refusals = [])
    {
    }
}

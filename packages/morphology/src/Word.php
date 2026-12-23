<?php

declare(strict_types=1);

namespace AdzerCMS\Morphology;

final readonly class Word
{
    /** @param non-empty-list<string> $forms */
    public function __construct(public array $forms, public string $lemma, public bool $service)
    {
    }
}

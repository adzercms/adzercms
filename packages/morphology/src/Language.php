<?php

declare(strict_types=1);

namespace AdzerCMS\Morphology;

use AdzerCMS\Morphology\Unit\Unit;

interface Language
{
    public function dictionary(): string;

    /**
     * @param \Closure(string): list<Analysis> $analyze
     *
     * @return list<list<Unit>>
     */
    public function units(Dictionary $dictionary, \Closure $analyze): array;
}

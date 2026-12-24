<?php

declare(strict_types=1);

namespace AdzerCMS\Opotopo;

// ACMS-OTO-0027
interface ItemPages
{
    /**
     * @param list<string> $keys
     *
     * @return array<array-key, ItemPage>
     */
    public function pages(array $keys): array;
}

<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Place;

final class Parts
{
    /**
     * @template TOwner of object
     * @template TRecord of object
     * @template TPart
     *
     * @param iterable<TOwner>                                             $owners
     * @param list<TRecord>                                                $records
     * @param \Closure(TOwner, non-empty-list<TRecord>): array<int, TPart> $give
     *
     * @return array<int, list<TPart>>
     */
    public static function gathered(iterable $owners, array $records, \Closure $give): array
    {
        if ([] === $records) {
            return [];
        }

        $gathered = [];
        foreach ($owners as $owner) {
            foreach ($give($owner, $records) as $id => $part) {
                $gathered[$id][] = $part;
            }
        }

        return $gathered;
    }
}

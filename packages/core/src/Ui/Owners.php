<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Ui;

// ACMS-CORE-1401
/** @template T of object */
final readonly class Owners
{
    /**
     * @param array<string, iterable<T>> $placed
     * @param iterable<T>                $asked
     */
    public function __construct(
        private array $placed,
        private iterable $asked,
    ) {
    }

    /** @return iterable<T> */
    public function of(string $place): iterable
    {
        return $this->placed[$place] ?? $this->asked;
    }
}

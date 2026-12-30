<?php

declare(strict_types=1);

namespace AdzerCMS\Contracts\Ui;

use Symfony\Contracts\Translation\TranslatableInterface;

final readonly class Column
{
    /**
     * @param \Closure(string): (string|list<int>) $order  the DQL of the value by the id of a record, or the ids of the records from the least value of a source out of the database
     * @param int                                  $weight of the place among the columns of all modules, the lighter goes first
     */
    public function __construct(
        public string $key,
        public TranslatableInterface $label,
        public \Closure $order,
        public bool $secondary = false,
        public int $weight = 100,
    ) {
    }
}

<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Journal;

use AdzerCMS\Core\Entity\JournalEntry;
use Symfony\Contracts\Translation\TranslatableInterface;

final readonly class JournalRow
{
    public function __construct(
        public JournalEntry $entry,
        public string|TranslatableInterface $record,
        public string|TranslatableInterface|null $field,
        public string|TranslatableInterface|\DateTimeImmutable|null $was,
        public string|TranslatableInterface|\DateTimeImmutable|null $became,
    ) {
    }
}

<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Journal;

use AdzerCMS\Core\Entity\User;
use Symfony\Contracts\Translation\TranslatableInterface;

final readonly class Suspicion
{
    public function __construct(
        public \DateTimeImmutable $day,
        public TranslatableInterface $sign,
        public int $number,
        public ?User $user,
        public ?TranslatableInterface $record = null,
        public ?string $url = null,
    ) {
    }
}

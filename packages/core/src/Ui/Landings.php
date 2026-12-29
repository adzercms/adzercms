<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Ui;

use AdzerCMS\Contracts\Ui\Landing;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

// ACMS-UI-0243
final readonly class Landings
{
    /** @param iterable<Landing> $landings */
    public function __construct(
        #[AutowireIterator(Landing::class)]
        private iterable $landings,
    ) {
    }

    public function lead(): bool
    {
        foreach ($this->landings as $landing) {
            if ($landing->leads()) {
                return true;
            }
        }

        return false;
    }

    /** @return array{route: string, params: array<string, string|int>}|null */
    public function of(int $subject): ?array
    {
        foreach ($this->landings as $landing) {
            $place = $landing->leads() ? $landing->landing($subject) : null;

            if (null !== $place) {
                return $place;
            }
        }

        return null;
    }
}

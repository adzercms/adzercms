<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Ui;

use AdzerCMS\Contracts\Ui\Fragment;
use Twig\Attribute\AsTwigFunction;

final readonly class Fragments
{
    /** @param Owners<Fragment> $owners */
    public function __construct(private Owners $owners)
    {
    }

    /** @return list<array{template: string, context: array<string, mixed>}> */
    #[AsTwigFunction('fragments')]
    public function of(string $place, ?int $subject = null): array
    {
        $parts = [];
        foreach ($this->owners->of($place) as $fragment) {
            $part = $place === $fragment->place() ? $fragment->fragment($subject) : null;
            if (null !== $part) {
                $parts[] = $part;
            }
        }

        return $parts;
    }

    public function declares(string $place): bool
    {
        foreach ($this->owners->of($place) as $fragment) {
            if ($place === $fragment->place()) {
                return true;
            }
        }

        return false;
    }
}

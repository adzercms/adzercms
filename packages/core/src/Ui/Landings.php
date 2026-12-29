<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Ui;

use AdzerCMS\Contracts\Ui\Landing;
use AdzerCMS\Core\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Contracts\Translation\TranslatableInterface;

// ACMS-UI-0243
final readonly class Landings
{
    /** @param iterable<Landing> $landings */
    public function __construct(
        #[AutowireIterator(Landing::class)]
        private iterable $landings,
        private Security $security,
    ) {
    }

    // ACMS-UI-0245
    public function group(): ?TranslatableInterface
    {
        $user = $this->security->getUser();

        if (!$user instanceof User) {
            return null;
        }

        foreach ($this->landings as $landing) {
            $group = $landing->leads() ? $landing->group((int) $user->getId()) : null;

            if (null !== $group) {
                return $group;
            }
        }

        return null;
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

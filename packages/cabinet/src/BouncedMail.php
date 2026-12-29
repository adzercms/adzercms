<?php

declare(strict_types=1);

namespace AdzerCMS\Cabinet;

use AdzerCMS\Contracts\Ui\Fragment;
use AdzerCMS\Core\Repository\UserRepository;

// ACMS-CORE-1009
final readonly class BouncedMail implements Fragment
{
    public function __construct(private UserRepository $users)
    {
    }

    public function place(): string
    {
        return self::CABINET_LANDING;
    }

    public function fragment(?int $subject): ?array
    {
        $user = null === $subject ? null : $this->users->find($subject);

        return null === $user?->getUndeliverableAt() ? null : ['template' => '@Cabinet/cabinet/_bounced.html.twig', 'context' => ['contact' => $user->getEmail()]];
    }
}

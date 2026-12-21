<?php

declare(strict_types=1);

namespace AdzerCMS\Balance\Ui;

use AdzerCMS\Contracts\Ui\Fragment;
use AdzerCMS\Core\Repository\UserRepository;

final readonly class BalanceHeader implements Fragment
{
    public function __construct(private UserRepository $users)
    {
    }

    public function place(): string
    {
        return self::HEADER;
    }

    public function fragment(?int $subject): ?array
    {
        $user = null === $subject ? null : $this->users->find($subject);

        return null === $user ? null : ['template' => '@Balance/_balance.html.twig', 'context' => ['user' => $user]];
    }
}

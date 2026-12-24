<?php

declare(strict_types=1);

namespace AdzerCMS\Balance\Ui;

use AdzerCMS\Contracts\Ui\Fragment;
use AdzerCMS\Core\Repository\UserRepository;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(priority: 20)]
final readonly class BalanceHome implements Fragment
{
    public function __construct(private UserRepository $users)
    {
    }

    public function place(): string
    {
        return self::CABINET_HOME;
    }

    public function fragment(?int $subject): ?array
    {
        $user = null === $subject ? null : $this->users->find($subject);

        return null === $user ? null : ['template' => '@Balance/_funding.html.twig', 'context' => ['user' => $user]];
    }
}

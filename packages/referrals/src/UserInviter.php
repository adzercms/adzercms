<?php

declare(strict_types=1);

namespace AdzerCMS\Referrals;

use AdzerCMS\Contracts\Ui\Fragment;
use AdzerCMS\Core\Repository\UserRepository;

final readonly class UserInviter implements Fragment
{
    public function __construct(private UserRepository $users, private Invites $invites)
    {
    }

    public function place(): string
    {
        return self::ADMIN_USER;
    }

    public function fragment(?int $subject): ?array
    {
        $user = null === $subject ? null : $this->users->find($subject);

        return null === $user ? null : ['template' => '@Referrals/admin/_user.html.twig', 'context' => [
            'inviter' => $this->invites->inviter($user),
            'invited' => $this->invites->count($user),
        ]];
    }
}

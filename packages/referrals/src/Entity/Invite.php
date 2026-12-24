<?php

declare(strict_types=1);

namespace AdzerCMS\Referrals\Entity;

use AdzerCMS\Core\Entity\User;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'referrals_invite')]
#[ORM\UniqueConstraint(name: 'uniq_referrals_invite_code', columns: ['code'])]
#[ORM\Index(name: 'idx_referrals_invite_inviter', columns: ['inviter_id'])]
class Invite
{
    private const int CODE_BYTES = 5;

    #[ORM\Column(length: 32)]
    private string $code;

    public function __construct(
        #[ORM\Id]
        #[ORM\OneToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private User $user,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(onDelete: 'SET NULL')]
        private ?User $inviter = null,
    ) {
        $this->code = bin2hex(random_bytes(self::CODE_BYTES));
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getInviter(): ?User
    {
        return $this->inviter;
    }

    public function getCode(): string
    {
        return $this->code;
    }
}

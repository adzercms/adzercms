<?php

declare(strict_types=1);

namespace AdzerCMS\Mobile\Entity;

use AdzerCMS\Mobile\Repository\TokenRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: TokenRepository::class)]
#[ORM\Table(name: 'mobile_token')]
#[ORM\UniqueConstraint(name: 'uniq_mobile_token', columns: ['token'])]
#[ORM\Index(name: 'idx_mobile_token_sent', columns: ['sent'])]
class Token
{
    public const LENGTH = 190;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: self::LENGTH, nullable: true)]
    private ?string $receipt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $sent = null;

    public function __construct(
        #[ORM\Column(length: self::LENGTH)]
        private string $token,
        #[ORM\Column]
        private \DateTimeImmutable $seen,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getToken(): string
    {
        return $this->token;
    }

    public function getSeen(): \DateTimeImmutable
    {
        return $this->seen;
    }

    public function getReceipt(): ?string
    {
        return $this->receipt;
    }

    public function getSent(): ?\DateTimeImmutable
    {
        return $this->sent;
    }

    public function see(\DateTimeImmutable $moment): void
    {
        $this->seen = $moment;
    }
}

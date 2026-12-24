<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Entity;

use AdzerCMS\Core\Repository\CabinetNoticeRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

use function Symfony\Component\Clock\now;

#[ORM\Entity(repositoryClass: CabinetNoticeRepository::class)]
#[ORM\Table(name: 'cabinet_notice')]
#[ORM\UniqueConstraint(name: 'uniq_cabinet_notice_idempotency', columns: ['idempotency'])]
#[ORM\Index(name: 'idx_cabinet_notice_user', columns: ['user_id', 'read_at'])]
#[ORM\Index(name: 'idx_cabinet_notice_created_at', columns: ['created_at'])]
class CabinetNotice
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $readAt = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private User $user,
        #[ORM\Column(type: Types::TEXT)]
        private string $title,
        #[ORM\Column(type: Types::TEXT)]
        private string $body,
        #[ORM\Column(length: 64, nullable: true)]
        private ?string $idempotency = null,
    ) {
        $this->createdAt = now();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function getBody(): string
    {
        return $this->body;
    }

    public function getIdempotency(): ?string
    {
        return $this->idempotency;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getReadAt(): ?\DateTimeImmutable
    {
        return $this->readAt;
    }

    public function read(\DateTimeImmutable $moment): self
    {
        $this->readAt ??= $moment;

        return $this;
    }
}

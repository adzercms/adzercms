<?php

declare(strict_types=1);

namespace AdzerCMS\Posts\Entity;

use AdzerCMS\Posts\PublicationState;
use AdzerCMS\Posts\Repository\PublicationRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

use function Symfony\Component\Clock\now;

#[ORM\Entity(repositoryClass: PublicationRepository::class)]
#[ORM\Table(name: 'posts_publication')]
#[ORM\UniqueConstraint(name: 'uniq_posts_publication_record', columns: ['source', 'record', 'channel'])]
#[ORM\Index(name: 'idx_posts_publication_state', columns: ['state', 'due_at'])]
class Publication
{
    public const int TITLE = 190;
    public const int ADDRESS = 2048;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: self::TITLE)]
    private string $title;

    #[ORM\Column(length: 16)]
    private PublicationState $state = PublicationState::Waiting;

    #[ORM\Column(type: Types::SMALLINT)]
    private int $attempts = 0;

    #[ORM\Column(length: self::ADDRESS, nullable: true)]
    private ?string $address = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $reason = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column]
    private \DateTimeImmutable $dueAt;

    public function __construct(
        #[ORM\Column(length: 32)]
        private string $source,
        #[ORM\Column(length: 64)]
        private string $record,
        #[ORM\Column(length: 32)]
        private string $channel,
        string $title,
    ) {
        $this->title = mb_substr($title, 0, self::TITLE);
        $this->createdAt = $this->dueAt = now();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function key(): string
    {
        return \sprintf('%d-%d', (int) $this->id, $this->createdAt->getTimestamp());
    }

    public function getSource(): string
    {
        return $this->source;
    }

    public function getRecord(): string
    {
        return $this->record;
    }

    public function getChannel(): string
    {
        return $this->channel;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function getState(): PublicationState
    {
        return $this->state;
    }

    public function getAttempts(): int
    {
        return $this->attempts;
    }

    public function getAddress(): ?string
    {
        return $this->address;
    }

    public function getReason(): ?string
    {
        return $this->reason;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getDueAt(): \DateTimeImmutable
    {
        return $this->dueAt;
    }

    public function isRefused(): bool
    {
        return PublicationState::Refused === $this->state;
    }

    public function isRemovable(): bool
    {
        return PublicationState::Waiting === $this->state || $this->isRefused();
    }

    public function publish(?string $address): void
    {
        $this->state = PublicationState::Published;
        $this->address = null === $address || mb_strlen($address) > self::ADDRESS ? null : $address;
        $this->reason = null;
    }

    public function postpone(string $reason, \DateTimeImmutable $due): void
    {
        $this->state = PublicationState::Waiting;
        $this->reason = $reason;
        $this->dueAt = $due;
        ++$this->attempts;
    }

    public function refuse(string $reason): void
    {
        $this->state = PublicationState::Refused;
        $this->reason = $reason;
    }

    public function repeat(): void
    {
        $this->state = PublicationState::Waiting;
        $this->reason = null;
        $this->attempts = 0;
        $this->dueAt = now();
    }
}

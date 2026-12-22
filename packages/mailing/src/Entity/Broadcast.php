<?php

declare(strict_types=1);

namespace AdzerCMS\Mailing\Entity;

use AdzerCMS\Mailing\Repository\BroadcastRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

use function Symfony\Component\Clock\now;

#[ORM\Entity(repositoryClass: BroadcastRepository::class)]
#[ORM\Table(name: 'mailing_broadcast')]
class Broadcast
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    public function __construct(
        #[ORM\Column(type: Types::TEXT)]
        private string $body,
        #[ORM\Column(length: 64)]
        private string $scope,
        #[ORM\Column(length: 190)]
        private string $selection,
        #[ORM\Column(length: 32)]
        private string $channel,
    ) {
        $this->createdAt = now();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getBody(): string
    {
        return $this->body;
    }

    public function getScope(): string
    {
        return $this->scope;
    }

    public function getSelection(): string
    {
        return $this->selection;
    }

    public function getChannel(): string
    {
        return $this->channel;
    }
}

<?php

declare(strict_types=1);

namespace AdzerCMS\Organizations\Entity;

use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Photo\PhotoRecord;
use AdzerCMS\Core\Ui\Activity;
use AdzerCMS\Organizations\Facsimiles;
use AdzerCMS\Organizations\Repository\OrganizationRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

use function Symfony\Component\Clock\now;

#[ORM\Entity(repositoryClass: OrganizationRepository::class)]
#[ORM\Table(name: 'organization')]
#[ORM\Index(name: 'idx_organization_inn', columns: ['inn'])]
class Organization implements PhotoRecord
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    private ?User $user = null;

    #[ORM\Embedded(class: Requisites::class, columnPrefix: false)]
    private Requisites $requisites;

    #[ORM\Column]
    private bool $active = true;

    #[ORM\Column]
    private bool $withoutSeal = false;

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $signature = null;

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $stamp = null;

    #[ORM\Column(length: 15, nullable: true)]
    private ?string $phone = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $email = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $site = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    public function __construct(?User $user = null)
    {
        $this->user = $user;
        $this->requisites = new Requisites();
        $this->createdAt = now();
    }

    public static function photoPlaces(): array
    {
        return ['signature' => Facsimiles::PLACE, 'stamp' => Facsimiles::PLACE];
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function isOperator(): bool
    {
        return null === $this->user;
    }

    public function getRequisites(): Requisites
    {
        return $this->requisites;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function state(): Activity
    {
        return Activity::of($this->active);
    }

    public function setActive(bool $active): self
    {
        $this->active = $active;

        return $this;
    }

    public function isWithoutSeal(): bool
    {
        return $this->withoutSeal;
    }

    public function setWithoutSeal(bool $withoutSeal): self
    {
        $this->withoutSeal = $withoutSeal;

        return $this;
    }

    public function getSignature(): ?string
    {
        return $this->signature;
    }

    public function setSignature(?string $signature): self
    {
        $this->signature = $signature;

        return $this;
    }

    public function getStamp(): ?string
    {
        return $this->stamp;
    }

    public function setStamp(?string $stamp): self
    {
        $this->stamp = $stamp;

        return $this;
    }

    public function getPhone(): ?string
    {
        return $this->phone;
    }

    public function setPhone(?string $phone): self
    {
        $this->phone = $phone;

        return $this;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(?string $email): self
    {
        $this->email = $email;

        return $this;
    }

    public function getSite(): ?string
    {
        return $this->site;
    }

    public function setSite(?string $site): self
    {
        $this->site = $site;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}

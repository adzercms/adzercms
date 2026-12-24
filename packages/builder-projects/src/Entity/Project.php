<?php

declare(strict_types=1);

namespace AdzerCMS\BuilderProjects\Entity;

use AdzerCMS\BuilderProjects\ProjectAccess;
use AdzerCMS\BuilderProjects\Repository\ProjectRepository;
use AdzerCMS\Core\Entity\User;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

use function Symfony\Component\Clock\now;

#[ORM\Entity(repositoryClass: ProjectRepository::class)]
#[ORM\Table(name: 'builder_projects')]
#[ORM\Index(name: 'idx_builder_projects_owner', columns: ['owner_id', 'edited'])]
#[ORM\UniqueConstraint(name: 'uniq_builder_projects_token', columns: ['token'])]
class Project
{
    public const NAME = 120;
    public const TOKEN = 32;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $edited;

    #[ORM\Column(length: 16, enumType: ProjectAccess::class, options: ['default' => 'personal'])]
    private ProjectAccess $access = ProjectAccess::Personal;

    #[ORM\Column(length: ProjectVersion::COVER, nullable: true)]
    private ?string $cover = null;

    #[ORM\Column(length: self::TOKEN)]
    private string $token;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private User $owner,
        #[ORM\Column(length: self::NAME)]
        private string $name,
    ) {
        $this->edited = now();
        $this->token = bin2hex(random_bytes(self::TOKEN / 2));
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOwner(): User
    {
        return $this->owner;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getCover(): ?string
    {
        return $this->cover;
    }

    public function getToken(): string
    {
        return $this->token;
    }

    public function present(string $name, string $cover): void
    {
        $this->name = $name;
        $this->cover = $cover;
        $this->touch();
    }

    public function getEdited(): \DateTimeImmutable
    {
        return $this->edited;
    }

    public function getAccess(): ProjectAccess
    {
        return $this->access;
    }

    public function setAccess(ProjectAccess $access): void
    {
        $this->access = $access;
        $this->touch();
    }

    public function touch(): void
    {
        $this->edited = now();
    }

    public function handOver(User $owner): void
    {
        $this->owner = $owner;
        $this->touch();
    }
}

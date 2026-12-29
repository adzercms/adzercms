<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Entity;

use AdzerCMS\Core\Repository\JournalEntryRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

use function Symfony\Component\Clock\now;

#[ORM\Entity(repositoryClass: JournalEntryRepository::class)]
#[ORM\Table(name: 'journal_entry')]
#[ORM\Index(name: 'idx_journal_entry_created_at', columns: ['created_at'])]
#[ORM\Index(name: 'idx_journal_entry_kind_created_at', columns: ['kind', 'created_at'])]
#[ORM\Index(name: 'idx_journal_entry_record_created_at', columns: ['kind', 'record_id', 'created_at'])]
#[ORM\Index(name: 'idx_journal_entry_user_created_at', columns: ['user_id', 'created_at'])]
class JournalEntry
{
    public const PRESENT = '1';
    private const NAME = 254;
    private const VALUE = 255;
    private const LEAD = 40;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(length: self::NAME, nullable: true)]
    private ?string $actor;

    #[ORM\Column(length: self::NAME)]
    private string $record;

    #[ORM\Column(length: self::VALUE, nullable: true)]
    private ?string $was;

    #[ORM\Column(length: self::VALUE, nullable: true)]
    private ?string $became;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(onDelete: 'SET NULL')]
        private ?User $user,
        ?string $actor,
        #[ORM\Column(length: 64)]
        private string $kind,
        string $record,
        #[ORM\Column(nullable: true)]
        private ?int $recordId,
        #[ORM\Column(length: 64, nullable: true)]
        private ?string $field,
        ?string $was,
        ?string $became,
        #[ORM\Column]
        private bool $concealed = false,
    ) {
        $this->createdAt = now();
        $this->actor = self::cut($actor, self::NAME);
        $this->record = (string) self::cut($record, self::NAME);
        $same = self::same($was, $became);
        $this->was = self::cut($was, self::VALUE, $same);
        $this->became = self::cut($became, self::VALUE, $same);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function getActor(): ?string
    {
        return $this->actor;
    }

    public function getKind(): string
    {
        return $this->kind;
    }

    public function getRecord(): string
    {
        return $this->record;
    }

    public function getRecordId(): ?int
    {
        return $this->recordId;
    }

    public function getField(): ?string
    {
        return $this->field;
    }

    public function getWas(): ?string
    {
        return $this->was;
    }

    public function getBecame(): ?string
    {
        return $this->became;
    }

    public function isConcealed(): bool
    {
        return $this->concealed;
    }

    // ACMS-CORE-1347
    private static function same(?string $was, ?string $became): int
    {
        if (max(mb_strlen((string) $was), mb_strlen((string) $became)) <= self::VALUE) {
            return 0;
        }

        return max(0, mb_strlen(mb_strcut((string) $was, 0, strspn((string) $was ^ (string) $became, "\0"))) - self::LEAD);
    }

    private static function cut(?string $value, int $length, int $from = 0): ?string
    {
        $value = null === $value || 0 === $from ? $value : '…'.mb_substr($value, $from);

        return null === $value || mb_strlen($value) <= $length ? $value : mb_substr($value, 0, $length - 1).'…';
    }
}

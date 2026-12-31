<?php

declare(strict_types=1);

namespace AdzerCMS\Balance\Entity;

use AdzerCMS\Balance\LedgerKind;
use AdzerCMS\Balance\Repository\LedgerEntryRepository;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Payments\Entity\Payment;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

use function Symfony\Component\Clock\now;

#[ORM\Entity(repositoryClass: LedgerEntryRepository::class)]
#[ORM\Table(name: 'ledger_entry')]
#[ORM\Index(name: 'idx_ledger_user_time', columns: ['user_id', 'occurred_at'])]
#[ORM\Index(name: 'idx_ledger_time', columns: ['occurred_at'])]
#[ORM\Index(name: 'idx_ledger_kind_sum', columns: ['currency', 'kind', 'user_id', 'amount'])]
class LedgerEntry
{
    public const DESCRIPTION_LIMIT = 255;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private User $user;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $occurredAt;

    #[ORM\Column(type: Types::DECIMAL, precision: 12, scale: 2)]
    private string $amount;

    #[ORM\Column(length: 3, options: ['default' => Money::CURRENCY])]
    private string $currency;

    #[ORM\Column(length: 32)]
    private string $kind;

    #[ORM\Column(length: self::DESCRIPTION_LIMIT)]
    private string $description;

    #[ORM\Column]
    private bool $manual;

    #[ORM\OneToOne]
    #[ORM\JoinColumn(nullable: true, unique: true)]
    private ?Payment $payment;

    #[ORM\Column(nullable: true)]
    private ?int $subject;

    public function __construct(
        User $user,
        LedgerKind $kind,
        string $amount,
        string $description,
        ?\DateTimeImmutable $at = null,
        ?Payment $payment = null,
        bool $manual = false,
        ?int $subject = null,
        string $currency = Money::CURRENCY,
    ) {
        $this->user = $user;
        $this->kind = $kind->key();
        $this->amount = Money::normalize($amount);
        $this->currency = $currency;
        $this->description = self::fitted($description);
        $this->occurredAt = $at ?? now();
        $this->payment = $payment;
        $this->manual = $manual;
        $this->subject = $subject;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getOccurredAt(): \DateTimeImmutable
    {
        return $this->occurredAt;
    }

    public function getAmount(): string
    {
        return $this->amount;
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function getKind(): string
    {
        return $this->kind;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    public function isManual(): bool
    {
        return $this->manual;
    }

    public function getPayment(): ?Payment
    {
        return $this->payment;
    }

    public function add(string $amount, string $tail): self
    {
        $this->amount = Money::add($this->amount, $amount);
        $this->description = self::fitted($this->description.'; '.$tail);

        return $this;
    }

    public function amend(string $amount, string $description, \DateTimeImmutable $at): self
    {
        $this->amount = Money::normalize($amount);
        $this->description = self::fitted($description);
        $this->occurredAt = $at;

        return $this;
    }

    private static function fitted(string $description): string
    {
        return mb_substr($description, 0, self::DESCRIPTION_LIMIT);
    }
}

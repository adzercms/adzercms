<?php

declare(strict_types=1);

namespace AdzerCMS\Invoices\Entity;

use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Invoices\InvoiceContent;
use AdzerCMS\Invoices\InvoiceStatus;
use AdzerCMS\Invoices\Repository\InvoiceRepository;
use AdzerCMS\Organizations\Entity\Organization;
use AdzerCMS\Organizations\Entity\Requisites;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

use function Symfony\Component\Clock\now;

/** @phpstan-type Item array{name: string, quantity: int, price: string} */
#[ORM\Entity(repositoryClass: InvoiceRepository::class)]
#[ORM\Table(name: 'invoice')]
#[ORM\Index(name: 'idx_invoice_status', columns: ['status', 'issued_at'])]
#[ORM\Index(name: 'idx_invoice_user', columns: ['user_id', 'issued_at'])]
class Invoice
{
    public const PURPOSE = 255;
    public const SUBJECT = 32;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 16, unique: true)]
    private string $number;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?Organization $payer;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?Organization $seller;

    #[ORM\Embedded(class: Requisites::class, columnPrefix: 'payer_')]
    private Requisites $payerRequisites;

    #[ORM\Embedded(class: Requisites::class, columnPrefix: 'seller_')]
    private Requisites $sellerRequisites;

    #[ORM\Column(type: Types::DECIMAL, precision: 12, scale: 2)]
    private string $amount;

    #[ORM\Column(type: Types::SMALLINT)]
    private int $vatPercent;

    #[ORM\Column(length: self::PURPOSE)]
    private string $purpose;

    #[ORM\Column(length: self::SUBJECT, nullable: true)]
    private ?string $subject = null;

    /** @var list<Item>|null */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $items = null;

    #[ORM\Column(options: ['default' => true])]
    private bool $acted = true;

    #[ORM\Column(length: 16, enumType: InvoiceStatus::class)]
    private InvoiceStatus $status = InvoiceStatus::Pending;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $issuedAt;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $dueAt;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $paidAt = null;

    #[ORM\Column(length: 16, nullable: true, unique: true)]
    private ?string $actNumber = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    public function __construct(
        string $number,
        User $user,
        Organization $payer,
        Organization $seller,
        string $amount,
        int $vatPercent,
        string $purpose,
        \DateTimeImmutable $issuedAt,
        \DateTimeImmutable $dueAt,
    ) {
        $this->number = $number;
        $this->user = $user;
        $this->payer = $payer;
        $this->seller = $seller;
        $this->payerRequisites = $payer->getRequisites()->copy();
        $this->sellerRequisites = $seller->getRequisites()->copy();
        $this->amount = $amount;
        $this->vatPercent = $vatPercent;
        $this->purpose = $purpose;
        $this->issuedAt = $issuedAt;
        $this->dueAt = $dueAt;
        $this->createdAt = now();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNumber(): string
    {
        return $this->number;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getPayer(): ?Organization
    {
        return $this->payer;
    }

    public function getSeller(): ?Organization
    {
        return $this->seller;
    }

    public function getPayerRequisites(): Requisites
    {
        return $this->payerRequisites;
    }

    public function getSellerRequisites(): Requisites
    {
        return $this->sellerRequisites;
    }

    public function getAmount(): string
    {
        return $this->amount;
    }

    public function getVatPercent(): int
    {
        return $this->vatPercent;
    }

    public function getVat(): string
    {
        return 0 === $this->vatPercent
            ? '0.00'
            : Money::sub($this->amount, Money::withoutPercent($this->amount, $this->vatPercent));
    }

    public function getNet(): string
    {
        return Money::sub($this->amount, $this->getVat());
    }

    public function getPurpose(): string
    {
        return $this->purpose;
    }

    public function bill(string $subject, InvoiceContent $content): self
    {
        $this->subject = $subject;
        $this->items = $content->items;
        $this->acted = $content->acted;

        return $this;
    }

    public function getSubject(): ?string
    {
        return $this->subject;
    }

    /** @return list<Item> */
    public function getItems(): array
    {
        return $this->items ?? [['name' => $this->purpose, 'quantity' => 1, 'price' => $this->amount]];
    }

    public function isActed(): bool
    {
        return $this->acted;
    }

    public function getStatus(): InvoiceStatus
    {
        return $this->status;
    }

    public function getIssuedAt(): \DateTimeImmutable
    {
        return $this->issuedAt;
    }

    public function getDueAt(): \DateTimeImmutable
    {
        return $this->dueAt;
    }

    public function getPaidAt(): ?\DateTimeImmutable
    {
        return $this->paidAt;
    }

    public function getActNumber(): ?string
    {
        return $this->actNumber;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function pay(?string $actNumber, \DateTimeImmutable $paidAt): self
    {
        $this->status = InvoiceStatus::Paid;
        $this->actNumber = $actNumber;
        $this->paidAt = $paidAt;

        return $this;
    }

    public function cancel(): self
    {
        $this->status = InvoiceStatus::Cancelled;

        return $this;
    }

    public function isPending(): bool
    {
        return InvoiceStatus::Pending === $this->status;
    }

    public function isPaid(): bool
    {
        return InvoiceStatus::Paid === $this->status;
    }
}

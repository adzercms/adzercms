<?php

declare(strict_types=1);

namespace AdzerCMS\Payments\Entity;

use AdzerCMS\Payments\Repository\ClosingRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

use function Symfony\Component\Clock\now;

/** @phpstan-import-type Item from Payment */
#[ORM\Entity(repositoryClass: ClosingRepository::class)]
#[ORM\Table(name: 'payment_closing')]
#[ORM\UniqueConstraint(name: 'uniq_payment_closing', columns: ['payment_id', 'series', 'number'])]
#[ORM\Index(name: 'idx_payment_closing_series', columns: ['series', 'number'])]
#[ORM\Index(name: 'idx_payment_closing_sent', columns: ['sent_at'])]
class Closing
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $sentAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $returnedAt = null;

    /** @param list<Item> $items */
    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Payment $payment,
        #[ORM\Column(length: 32)]
        private string $series,
        #[ORM\Column(length: 32)]
        private string $number,
        #[ORM\Column(type: Types::JSON)]
        private array $items,
        #[ORM\Column(type: Types::DECIMAL, precision: 12, scale: 2)]
        private string $amount,
        #[ORM\Column(length: 16, nullable: true)]
        private ?string $phone,
        #[ORM\Column(length: 254, nullable: true)]
        private ?string $email,
    ) {
        $this->createdAt = now();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPayment(): Payment
    {
        return $this->payment;
    }

    public function getSeries(): string
    {
        return $this->series;
    }

    public function getNumber(): string
    {
        return $this->number;
    }

    public function key(): string
    {
        return \sprintf('%s-%s-%s', $this->payment->getNumber(), $this->series, $this->number);
    }

    /** @return list<Item> */
    public function getItems(): array
    {
        return $this->items;
    }

    public function getAmount(): string
    {
        return $this->amount;
    }

    public function getPhone(): ?string
    {
        return $this->phone;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function isSent(): bool
    {
        return null !== $this->sentAt;
    }

    public function send(): void
    {
        $this->sentAt = now();
    }

    public function isReturned(): bool
    {
        return null !== $this->returnedAt;
    }

    public function return(): void
    {
        $this->returnedAt ??= now();
    }
}

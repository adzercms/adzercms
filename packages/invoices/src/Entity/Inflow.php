<?php

declare(strict_types=1);

namespace AdzerCMS\Invoices\Entity;

use AdzerCMS\Invoices\BankInflow;
use AdzerCMS\Invoices\InflowState;
use AdzerCMS\Invoices\Repository\InflowRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

use function Symfony\Component\Clock\now;

#[ORM\Entity(repositoryClass: InflowRepository::class)]
#[ORM\Table(name: 'inflow')]
#[ORM\Index(name: 'idx_inflow_day', columns: ['day'])]
#[ORM\Index(name: 'idx_inflow_state', columns: ['state', 'day'])]
class Inflow
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 64, unique: true)]
    private string $uid;

    #[ORM\Column(length: 20)]
    private string $account;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $day;

    #[ORM\Column(type: Types::DECIMAL, precision: 12, scale: 2)]
    private string $amount;

    #[ORM\Column(length: 12, nullable: true)]
    private ?string $payerInn;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $payerName;

    #[ORM\Column(length: 255)]
    private string $purpose;

    #[ORM\Column(length: 16, enumType: InflowState::class)]
    private InflowState $state = InflowState::Waiting;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?Invoice $invoice = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    public function __construct(BankInflow $inflow)
    {
        $this->uid = $inflow->uid;
        $this->account = $inflow->account;
        $this->day = $inflow->day;
        $this->amount = $inflow->amount;
        $this->payerInn = $inflow->payerInn;
        $this->payerName = $inflow->payerName;
        $this->purpose = $inflow->purpose;
        $this->createdAt = now();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUid(): string
    {
        return $this->uid;
    }

    public function getAccount(): string
    {
        return $this->account;
    }

    public function getDay(): \DateTimeImmutable
    {
        return $this->day;
    }

    public function getAmount(): string
    {
        return $this->amount;
    }

    public function getPayerInn(): ?string
    {
        return $this->payerInn;
    }

    public function getPayerName(): ?string
    {
        return $this->payerName;
    }

    public function getPurpose(): string
    {
        return $this->purpose;
    }

    public function getState(): InflowState
    {
        return $this->state;
    }

    public function getInvoice(): ?Invoice
    {
        return $this->invoice;
    }

    public function isWaiting(): bool
    {
        return InflowState::Waiting === $this->state;
    }

    public function settle(Invoice $invoice): self
    {
        $this->state = InflowState::Paid;
        $this->invoice = $invoice;

        return $this;
    }

    public function resolve(): self
    {
        $this->state = InflowState::Resolved;

        return $this;
    }

    public function acquire(): self
    {
        $this->state = InflowState::Acquired;

        return $this;
    }
}

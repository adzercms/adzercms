<?php

declare(strict_types=1);

namespace AdzerCMS\Leads\Entity;

use AdzerCMS\Core\Entity\Origin;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Leads\Bill;
use AdzerCMS\Leads\Repository\LeadRepository;
use AdzerCMS\Leads\Slice;
use AdzerCMS\Leads\StageGroup;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

use function Symfony\Component\Clock\now;

#[ORM\Entity(repositoryClass: LeadRepository::class)]
#[ORM\Table(name: 'leads')]
#[ORM\UniqueConstraint(name: 'uniq_leads_pay_key', columns: ['pay_key'])]
#[ORM\Index(name: 'idx_leads_stage_arrived', columns: ['stage_id', 'arrived'])]
#[ORM\Index(name: 'idx_leads_arrived', columns: ['arrived'])]
#[ORM\Index(name: 'idx_leads_phone', columns: ['phone'])]
#[ORM\Index(name: 'idx_leads_email', columns: ['email'])]
#[ORM\Index(name: 'idx_leads_due', columns: ['due'])]
#[ORM\Index(name: 'idx_leads_topic', columns: ['topic'])]
class Lead
{
    public const TOPIC = 190;
    public const NAME = 190;
    public const PHONE = 32;
    public const EMAIL = 254;
    public const MESSAGE = 5000;
    public const PAGE = 255;
    public const REASON = 255;
    public const PAY_KEY = 32;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Stage $stage;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?User $manager = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $due = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 12, scale: 2, nullable: true)]
    private ?string $amount = null;

    #[ORM\Column(length: self::REASON, nullable: true)]
    private ?string $reason = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $arrived;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $staged;

    /** @var Collection<int, LeadAttachment> */
    #[ORM\OneToMany(targetEntity: LeadAttachment::class, mappedBy: 'lead', cascade: ['remove'])]
    #[ORM\OrderBy(['id' => 'ASC'])]
    private Collection $attachments;

    #[ORM\Column(length: 16, nullable: true, enumType: Bill::class)]
    private ?Bill $bill = null;

    #[ORM\Column(length: self::PAY_KEY, nullable: true)]
    private ?string $payKey = null;

    /** @var Collection<int, LeadPayment> */
    #[ORM\OneToMany(targetEntity: LeadPayment::class, mappedBy: 'lead', cascade: ['persist'])]
    private Collection $payments;

    #[ORM\Embedded(class: Origin::class, columnPrefix: 'origin_')]
    private Origin $origin;

    public function __construct(
        Stage $stage,
        #[ORM\Column(length: self::TOPIC, nullable: true)]
        private ?string $topic,
        #[ORM\Column(length: self::NAME, nullable: true)]
        private ?string $name,
        #[ORM\Column(length: self::PHONE, nullable: true)]
        private ?string $phone,
        #[ORM\Column(length: self::EMAIL, nullable: true)]
        private ?string $email,
        #[ORM\Column(type: Types::TEXT, nullable: true)]
        private ?string $message,
        #[ORM\Column(length: self::PAGE, nullable: true)]
        private ?string $page = null,
    ) {
        $this->stage = $stage;
        $this->arrived = now();
        $this->staged = $this->arrived;
        $this->attachments = new ArrayCollection();
        $this->payments = new ArrayCollection();
        $this->origin = new Origin();
    }

    public function getOrigin(): Origin
    {
        return $this->origin;
    }

    /** @return Collection<int, LeadAttachment> */
    public function getAttachments(): Collection
    {
        return $this->attachments;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getStage(): Stage
    {
        return $this->stage;
    }

    public function getTopic(): ?string
    {
        return $this->topic;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function getPhone(): ?string
    {
        return $this->phone;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function getMessage(): ?string
    {
        return $this->message;
    }

    public function getPage(): ?string
    {
        return $this->page;
    }

    public function getManager(): ?User
    {
        return $this->manager;
    }

    public function getDue(): ?\DateTimeImmutable
    {
        return $this->due;
    }

    public function isOverdue(): bool
    {
        return null !== $this->due && $this->due < now() && \in_array($this->stage->getGroup(), Slice::Overdue->groups(), true);
    }

    public function getAmount(): ?string
    {
        return $this->amount;
    }

    public function price(?string $amount): void
    {
        $this->amount = $amount;
    }

    public function handle(Stage $stage, ?User $manager, ?\DateTimeImmutable $due, ?string $amount, ?string $reason): void
    {
        $this->move($stage, $reason);
        $this->manager = $manager;
        $this->due = $due;
        $this->amount = $amount;
    }

    public function move(Stage $stage, ?string $reason): void
    {
        if ($stage !== $this->stage) {
            $this->stage = $stage;
            $this->staged = now();
        }
        $this->reason = StageGroup::Refused === $stage->getGroup() ? $reason : null;
    }

    public function getBill(): ?Bill
    {
        return $this->bill;
    }

    public function getPayKey(): ?string
    {
        return $this->payKey;
    }

    /** @return list<int> */
    public function getPaymentIds(): array
    {
        return array_values($this->payments->map(static fn (LeadPayment $payment): int => $payment->getPaymentId())->toArray());
    }

    public function issue(): void
    {
        $this->payKey ??= bin2hex(random_bytes(self::PAY_KEY / 2));
        $this->bill = Bill::Awaiting;
    }

    public function pay(int $payment): void
    {
        $this->payments->add(new LeadPayment($this, $payment));
    }

    public function settle(bool $resume): bool
    {
        if (Bill::Paid === $this->bill || (Bill::Awaiting !== $this->bill && !$resume)) {
            return false;
        }
        $this->bill = Bill::Paid;

        return true;
    }

    public function unsettle(): void
    {
        $this->bill = $this->stage->getGroup()->payable() ? Bill::Awaiting : null;
    }

    public function withdraw(bool $returned): void
    {
        $this->bill = match (true) {
            $returned => Bill::Refunded,
            Bill::Awaiting === $this->bill => null,
            default => $this->bill,
        };
    }

    public function refund(): void
    {
        $this->bill = Bill::Paid === $this->bill ? $this->bill : Bill::Refunded;
    }

    public function getReason(): ?string
    {
        return $this->reason;
    }

    public function getArrived(): \DateTimeImmutable
    {
        return $this->arrived;
    }

    public function getStaged(): \DateTimeImmutable
    {
        return $this->staged;
    }
}

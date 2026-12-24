<?php

declare(strict_types=1);

namespace AdzerCMS\Opotopo\Entity;

use AdzerCMS\Opotopo\Order\FulfillmentState;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Opotopo\SellerApi\Api\Model\FulfillmentResponseDto;
use Opotopo\SellerApi\Orders\DispatchForm;

use function Symfony\Component\Clock\now;

// ACMS-OTO-0021
#[ORM\Entity]
#[ORM\Table(name: 'opotopo_fulfillment')]
class Fulfillment
{
    #[ORM\Id]
    #[ORM\Column(type: Types::GUID)]
    private string $id;

    #[ORM\Column(length: 32)]
    private string $status = '';

    #[ORM\Column(length: 32)]
    private string $method = '';

    /** @var list<string> */
    #[ORM\Column(type: Types::JSON)]
    private array $actions = [];

    #[ORM\Column(type: Types::GUID, nullable: true)]
    private ?string $shipmentId = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $carrierName = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $trackingNumber = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $dueAt = null;

    public function __construct(string $id)
    {
        $this->id = $id;
    }

    public function follow(FulfillmentResponseDto $fulfillment): void
    {
        $this->status = $fulfillment->status;
        $this->method = $fulfillment->method;
        $this->actions = $fulfillment->availableActions;
        $this->shipmentId = $fulfillment->shipmentId;
        $this->carrierName = $fulfillment->carrierName;
        $this->trackingNumber = $fulfillment->trackingNumber;
        $due = match ($this->getState()) {
            FulfillmentState::Pending => $fulfillment->dispatchDueAt,
            FulfillmentState::Ready => $fulfillment->pickupDueAt,
            default => null,
        };
        if ($due?->getTimestamp() !== $this->dueAt?->getTimestamp()) {
            $this->dueAt = null === $due ? null : now()->setTimestamp($due->getTimestamp());
        }
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getState(): ?FulfillmentState
    {
        return FulfillmentState::tryFrom($this->status);
    }

    public function can(string $action): bool
    {
        return \in_array($action, $this->actions, true);
    }

    public function getStep(): string
    {
        return match (true) {
            DispatchForm::PICKUP === $this->method => 'pickup',
            FulfillmentState::Pending === $this->getState() => 'delivery',
            default => 'tracking',
        };
    }

    public function isCarried(): bool
    {
        return \in_array($this->method, DispatchForm::CARRIER, true);
    }

    public function getShipmentId(): ?string
    {
        return $this->shipmentId;
    }

    public function getTracking(): string
    {
        return implode(' ', array_filter([$this->carrierName, $this->trackingNumber]));
    }

    public function getDueAt(): ?\DateTimeImmutable
    {
        return $this->dueAt;
    }
}

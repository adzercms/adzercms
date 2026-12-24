<?php

declare(strict_types=1);

namespace AdzerCMS\Opotopo\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'opotopo_delivery')]
#[ORM\Index(name: 'idx_opotopo_delivery_processed_at', columns: ['processed_at'])]
class Delivery
{
    #[ORM\Id]
    #[ORM\Column(length: 190)]
    private string $webhookId;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $processedAt;

    public function __construct(string $webhookId, \DateTimeImmutable $processedAt)
    {
        $this->webhookId = $webhookId;
        $this->processedAt = $processedAt;
    }

    public function getWebhookId(): string
    {
        return $this->webhookId;
    }

    public function getProcessedAt(): \DateTimeImmutable
    {
        return $this->processedAt;
    }
}

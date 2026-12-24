<?php

declare(strict_types=1);

namespace AdzerCMS\Leads\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'lead_payment')]
#[ORM\Index(name: 'idx_lead_payment_lead', columns: ['lead_id'])]
class LeadPayment
{
    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'payments')]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Lead $lead,
        #[ORM\Id]
        #[ORM\Column]
        private int $paymentId,
    ) {
    }

    public function getLead(): Lead
    {
        return $this->lead;
    }

    public function getPaymentId(): int
    {
        return $this->paymentId;
    }
}

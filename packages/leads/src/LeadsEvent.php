<?php

declare(strict_types=1);

namespace AdzerCMS\Leads;

use AdzerCMS\Contracts\Notice\Event;

enum LeadsEvent: string implements Event
{
    case NewLead = 'leads.event.new_lead';
    case LeadPaid = 'leads.event.lead_paid';

    public function key(): string
    {
        return $this->value;
    }

    public function template(): string
    {
        return match ($this) {
            self::NewLead => '@Leads/notice/new_lead',
            self::LeadPaid => '@Leads/notice/lead_paid',
        };
    }

    public function awaited(): bool
    {
        return false;
    }
}

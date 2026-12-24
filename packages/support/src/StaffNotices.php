<?php

declare(strict_types=1);

namespace AdzerCMS\Support;

use AdzerCMS\Core\Notice\Notifier;
use AdzerCMS\Core\Repository\UserRepository;
use AdzerCMS\Support\Entity\Ticket;
use AdzerCMS\Support\Entity\TicketMessage;

// ACMS-SUP-0039
final readonly class StaffNotices
{
    private const DAILY = 'daily';

    public function __construct(
        private StaffDigest $digest,
        private UserRepository $users,
        private Notifier $notifier,
    ) {
    }

    public function waiting(Ticket $ticket, TicketMessage $message): void
    {
        $this->notifier->each($this->users->admins(), SupportEvent::TicketWaiting, ['ticket' => $ticket], (string) $message->getId());
    }

    public function daily(): void
    {
        $digest = $this->digest->collect(false);
        if ([] !== $digest['summary']) {
            $this->notifier->each($this->users->admins(), SupportEvent::StaffDigest, $digest, self::DAILY);
        }
    }
}

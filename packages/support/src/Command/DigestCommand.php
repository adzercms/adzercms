<?php

declare(strict_types=1);

namespace AdzerCMS\Support\Command;

use AdzerCMS\Contracts\Schedule\Scheduled;
use AdzerCMS\Support\StaffNotices;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;

#[AsCommand(name: 'adzercms:digest', description: 'Tells the administrators what waits for them')]
#[Scheduled('0 9 * * *')]
final class DigestCommand
{
    public function __construct(private readonly StaffNotices $notices)
    {
    }

    public function __invoke(): int
    {
        $this->notices->daily();

        return Command::SUCCESS;
    }
}

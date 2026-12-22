<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Schedule\Fixture;

use AdzerCMS\Contracts\Schedule\Scheduled;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;

#[AsCommand(name: self::NAME, description: 'Scheduled every minute, fails')]
#[Scheduled(self::CRON)]
final class Fault
{
    public const NAME = 'adzercms-test:fault';
    public const CRON = '* * * * *';

    public function __invoke(): int
    {
        return Command::FAILURE;
    }
}

<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Schedule\Fixture;

use AdzerCMS\Contracts\Schedule\Scheduled;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: self::NAME, description: 'Scheduled every minute, ends by a signal')]
#[Scheduled(self::CRON)]
final class Killed
{
    public const NAME = 'adzercms-test:killed';
    public const CRON = '* * * * *';
    public const OUTCOME = 128 + self::SIGNAL;
    private const SIGNAL = 9;

    public function __invoke(): never
    {
        posix_kill(posix_getpid(), self::SIGNAL);

        exit();
    }
}

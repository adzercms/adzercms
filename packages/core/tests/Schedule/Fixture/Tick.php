<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Schedule\Fixture;

use AdzerCMS\Contracts\Schedule\Scheduled;
use AdzerCMS\Core\Module\Tree;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: self::NAME, description: 'Scheduled every minute, awaits the entry of the instance alone')]
#[Scheduled(self::CRON)]
final class Tick
{
    public const NAME = 'adzercms-test:tick';
    public const CRON = '* * * * *';
    public const LINE = 'tick';
    public const ENTERED = 'entered';
    public const ALONE = 'alone';

    public function __invoke(OutputInterface $output): int
    {
        $output->writeln(self::LINE);
        $entry = $GLOBALS[Tree::ENTERED] ?? null;
        if (\is_resource($entry)) {
            $output->writeln(self::ENTERED);
            flock($entry, \LOCK_UN);
            flock($entry, \LOCK_EX);
            $output->writeln(self::ALONE);
        }

        return Command::SUCCESS;
    }
}

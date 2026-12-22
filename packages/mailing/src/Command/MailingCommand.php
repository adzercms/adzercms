<?php

declare(strict_types=1);

namespace AdzerCMS\Mailing\Command;

use AdzerCMS\Contracts\Schedule\Scheduled;
use AdzerCMS\Mailing\Broadcasts;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'adzercms:mailing', description: 'Sends the queued broadcasts outside quiet hours')]
#[Scheduled('* * * * *')]
final class MailingCommand
{
    public function __construct(private readonly Broadcasts $broadcasts)
    {
    }

    public function __invoke(OutputInterface $output): int
    {
        foreach ($this->broadcasts->send() as $number => $counts) {
            $output->writeln(\sprintf('broadcast %d: sent %d, failed %d', $number, $counts['sent'], $counts['failed']));
        }

        return Command::SUCCESS;
    }
}

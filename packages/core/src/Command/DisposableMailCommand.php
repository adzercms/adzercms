<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Command;

use AdzerCMS\Contracts\Schedule\Scheduled;
use AdzerCMS\Core\Account\DisposableMail;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'adzercms:disposable-mail', description: 'Refreshes the list of disposable email domains refused at registration and as a new address of a user')]
#[Scheduled('50 4 * * *')]
final readonly class DisposableMailCommand
{
    public function __construct(private DisposableMail $disposable)
    {
    }

    public function __invoke(OutputInterface $output): int
    {
        $output->writeln(\sprintf('disposable email domains: %d', $this->disposable->refresh()));

        return Command::SUCCESS;
    }
}

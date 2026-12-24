<?php

declare(strict_types=1);

namespace AdzerCMS\Posts\Command;

use AdzerCMS\Contracts\Schedule\Scheduled;
use AdzerCMS\Posts\Publications;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'adzercms:posts', description: 'Publishes the waiting records of the site in the channels of its owner')]
#[Scheduled('* * * * *')]
final class PostsCommand
{
    public function __construct(private readonly Publications $publications)
    {
    }

    public function __invoke(OutputInterface $output): int
    {
        foreach ($this->publications->send() as $id => $state) {
            $output->writeln(\sprintf('publication %d: %s', $id, $state->value));
        }

        return Command::SUCCESS;
    }
}

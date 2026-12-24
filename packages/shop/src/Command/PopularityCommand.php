<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Command;

use AdzerCMS\Contracts\Schedule\Scheduled;
use AdzerCMS\Shop\Popularity;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'adzercms:shop:popularity', description: 'Counts the sales of the products and marks the popular ones')]
#[Scheduled('30 3 * * *')]
final class PopularityCommand
{
    public function __construct(private readonly Popularity $popularity)
    {
    }

    public function __invoke(OutputInterface $output): int
    {
        $output->writeln(\sprintf('products changed: %d', $this->popularity->recount()));

        return Command::SUCCESS;
    }
}

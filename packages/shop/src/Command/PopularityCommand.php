<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Command;

use AdzerCMS\Contracts\Schedule\Scheduled;
use AdzerCMS\Shop\Popularity;
use AdzerCMS\Shop\Sale\Prices;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'adzercms:shop:popularity', description: 'Counts the sales of the products, marks the popular ones and brings the prices in line with the discounts of the modules')]
#[Scheduled('30 3 * * *')]
final class PopularityCommand
{
    public function __construct(private readonly Popularity $popularity, private readonly Prices $prices)
    {
    }

    public function __invoke(OutputInterface $output): int
    {
        $output->writeln(\sprintf('products changed: %d, prices changed: %d', $this->popularity->recount(), $this->prices->recount()));

        return Command::SUCCESS;
    }
}

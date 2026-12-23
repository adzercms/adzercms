<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Command;

use AdzerCMS\Contracts\Schedule\Scheduled;
use AdzerCMS\Shop\Orders;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'adzercms:shop', description: 'Cancels orders past their term of payment')]
#[Scheduled('*/5 * * * *')]
final class ShopCommand
{
    public function __construct(private readonly Orders $orders)
    {
    }

    public function __invoke(OutputInterface $output): int
    {
        $cancelled = $this->orders->cancelOverdue();
        if ([] !== $cancelled) {
            $output->writeln(\sprintf('cancelled past the term: %s', implode(', ', $cancelled)));
        }

        return Command::SUCCESS;
    }
}

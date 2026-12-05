<?php

declare(strict_types=1);

namespace AdzerCMS\Mobile\Command;

use AdzerCMS\Contracts\Schedule\Scheduled;
use AdzerCMS\Mobile\Push;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'adzercms:mobile', description: 'Asks the push delivery module for the receipts of pushes past their term: a gone device drops its token, an answered or expired receipt is cleared')]
#[Scheduled('*/15 * * * *')]
final readonly class MobileCommand
{
    public function __construct(private Push $push)
    {
    }

    public function __invoke(OutputInterface $output): int
    {
        $receipts = $this->push->receipts();
        $output->writeln(\sprintf('tokens of gone devices dropped: %d', $receipts['dropped']));
        $output->writeln(\sprintf('receipts cleared: %d', $receipts['cleared']));
        if (null !== $receipts['failure']) {
            $output->writeln(\sprintf('receipts wait for the next run, the delivery service failed: %s', $receipts['failure']));
        }

        return Command::SUCCESS;
    }
}

<?php

declare(strict_types=1);

namespace AdzerCMS\Invoices\Command;

use AdzerCMS\Contracts\Schedule\Scheduled;
use AdzerCMS\Invoices\Invoices;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

use function Symfony\Component\Clock\now;

#[AsCommand(name: 'adzercms:invoices', description: 'Cancels invoices past their term of payment')]
#[Scheduled('10 3 * * *')]
final class InvoiceCommand
{
    public function __construct(private readonly Invoices $invoices)
    {
    }

    public function __invoke(OutputInterface $output): int
    {
        $cancelled = $this->invoices->cancelOverdue(now());
        if ([] !== $cancelled) {
            $output->writeln(\sprintf('cancelled past the term: %s', implode(', ', $cancelled)));
        }

        return Command::SUCCESS;
    }
}

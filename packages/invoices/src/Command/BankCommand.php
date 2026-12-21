<?php

declare(strict_types=1);

namespace AdzerCMS\Invoices\Command;

use AdzerCMS\Contracts\Schedule\Scheduled;
use AdzerCMS\Invoices\BankFailed;
use AdzerCMS\Invoices\Inflows;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Contracts\Translation\TranslatorInterface;

use function Symfony\Component\Clock\now;

#[AsCommand(name: 'adzercms:bank', description: 'Bank link: app secret rotation, statement and invoice payment by inflows')]
#[Scheduled('*/10 * * * *')]
final class BankCommand
{
    public function __construct(
        private readonly Inflows $inflows,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        try {
            $read = $this->inflows->read(now());
        } catch (BankFailed $failure) {
            $io->error($failure->reason->trans($this->translator));

            return Command::FAILURE;
        }

        if ([] !== $read['paid']) {
            $io->writeln(\sprintf('paid by statement: %s', implode(', ', $read['paid'])));
        }
        if ($read['waiting'] > 0) {
            $io->writeln(\sprintf('inflows awaiting the operator: %d', $read['waiting']));
        }

        return Command::SUCCESS;
    }
}

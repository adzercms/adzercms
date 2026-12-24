<?php

declare(strict_types=1);

namespace AdzerCMS\Opotopo\Command;

use AdzerCMS\Contracts\Schedule\Scheduled;
use AdzerCMS\Opotopo\Changes;
use AdzerCMS\Opotopo\Export;
use AdzerCMS\Opotopo\ExportJob;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

// ACMS-OTO-0020
#[AsCommand(name: 'adzercms:opotopo-changes', description: 'Sends the items changed since the last run to OPOTOPO')]
#[Scheduled('* * * * *')]
final class ChangesCommand
{
    public function __construct(
        private readonly Changes $changes,
        private readonly ExportJob $job,
        private readonly Export $export,
    ) {
    }

    public function __invoke(OutputInterface $output): int
    {
        return $this->changes->pending() ? $this->job->run($output, false, $this->export->changed(...)) : Command::SUCCESS;
    }
}

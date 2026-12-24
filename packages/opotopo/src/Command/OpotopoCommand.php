<?php

declare(strict_types=1);

namespace AdzerCMS\Opotopo\Command;

use AdzerCMS\Contracts\Schedule\Scheduled;
use AdzerCMS\Opotopo\Export;
use AdzerCMS\Opotopo\ExportJob;
use Opotopo\SellerApi\SellerApiClient;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'adzercms:opotopo', description: 'Exports the catalogs of the modules to OPOTOPO as seller listings through the Seller API')]
#[Scheduled('30 * * * *')]
final class OpotopoCommand
{
    public function __construct(private readonly ExportJob $job, private readonly Export $export)
    {
    }

    public function __invoke(
        OutputInterface $output,
        #[Option('Send every item, unchanged ones too')] bool $full = false,
        #[Option('Only the catalog of this name')] ?string $catalog = null,
    ): int {
        if (null !== $catalog && !isset($this->export->named()[$catalog])) {
            $output->writeln(\sprintf('unknown catalog %s, catalogs: %s', $catalog, implode(', ', array_keys($this->export->named())) ?: 'none'));

            return Command::FAILURE;
        }

        return $this->job->run($output, true, fn (SellerApiClient $client): array => [$this->export->run($client, $catalog, $full)]);
    }
}

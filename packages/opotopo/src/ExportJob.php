<?php

declare(strict_types=1);

namespace AdzerCMS\Opotopo;

use Opotopo\SellerApi\ApiException;
use Opotopo\SellerApi\SellerApiClient;
use Opotopo\SellerApi\Sync\SyncReport;
use Psr\Http\Client\ClientExceptionInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Lock\LockFactory;

final readonly class ExportJob
{
    private const LOCK = 'adzercms.opotopo';

    public function __construct(private SellerClient $seller, private LockFactory $locks)
    {
    }

    /** @param \Closure(SellerApiClient): iterable<SyncReport> $export */
    public function run(OutputInterface $output, bool $waits, \Closure $export): int
    {
        $client = $this->seller->open();
        if (null === $client) {
            $output->writeln(\sprintf('not configured: %s', OpotopoSettings::KEY));

            return Command::SUCCESS;
        }

        $lock = $this->locks->createLock(self::LOCK);
        if (!$lock->acquire($waits)) {
            return Command::SUCCESS;
        }

        try {
            foreach ($export($client) as $report) {
                self::tell($output, $report);
            }
        } catch (ApiException|ClientExceptionInterface $failure) {
            $output->writeln(\sprintf('OPOTOPO unavailable: %s', $failure->getMessage()));

            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }

    private static function tell(OutputInterface $output, SyncReport $report): void
    {
        $output->writeln(\sprintf('created %d, updated %d, unchanged %d, archived %d', $report->created, $report->updated, $report->skipped, $report->archived));
        foreach ($report->failures as $failure) {
            $output->writeln(\sprintf('refused %s %s: %s %s', $failure['catalog'], $failure['sku'], $failure['error'], json_encode($failure['details'], \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR)));
        }
    }
}

<?php

declare(strict_types=1);

namespace AdzerCMS\Opotopo\Command;

use AdzerCMS\Contracts\Schedule\Scheduled;
use AdzerCMS\Opotopo\OpotopoSettings;
use AdzerCMS\Opotopo\Order\Connection;
use AdzerCMS\Opotopo\Order\Events;
use AdzerCMS\Opotopo\SellerClient;
use Opotopo\SellerApi\ApiException;
use Opotopo\SellerApi\Problem;
use Psr\Http\Client\ClientExceptionInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Lock\LockFactory;

#[AsCommand(name: 'adzercms:opotopo-events', description: 'Subscribes the site to the orders of OPOTOPO and passes the missed events to the modules')]
#[Scheduled('25 * * * *')]
final class EventsCommand
{
    private const LOCK = 'adzercms.opotopo.events';

    public function __construct(
        private readonly SellerClient $seller,
        private readonly Events $events,
        private readonly Connection $connection,
        private readonly LockFactory $locks,
    ) {
    }

    public function __invoke(OutputInterface $output): int
    {
        if (!$this->events->followed()) {
            $output->writeln('no module follows the orders');

            return Command::SUCCESS;
        }

        $client = $this->seller->open();
        if (null === $client) {
            $output->writeln(\sprintf('not configured: %s', OpotopoSettings::KEY));

            return Command::SUCCESS;
        }

        $lock = $this->locks->createLock(self::LOCK);
        if (!$lock->acquire()) {
            return Command::SUCCESS;
        }

        try {
            $this->connection->maintain($client);
        } catch (ApiException|ClientExceptionInterface $failure) {
            $this->connection->failed($failure);
            $output->writeln(\sprintf('OPOTOPO refused: %s', Problem::message($failure)));

            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }
}

<?php

declare(strict_types=1);

namespace AdzerCMS\Payments\Command;

use AdzerCMS\Contracts\Schedule\Scheduled;
use AdzerCMS\Payments\Closings;
use AdzerCMS\Payments\PaymentService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'adzercms:payments', description: 'Settles started payments by asking the provider, cancels stale ones, returns the money of refunded ones and sends closing receipts')]
#[Scheduled('*/5 * * * *')]
final class PaymentCommand
{
    public function __construct(private readonly PaymentService $payments, private readonly Closings $closings)
    {
    }

    public function __invoke(OutputInterface $output): int
    {
        $round = $this->payments->settleStarted();
        if ([] !== $round['settled']) {
            $output->writeln(\sprintf('settled by asking: %s', implode(', ', $round['settled'])));
        }

        $stale = $this->payments->cancelStale();
        if ($stale > 0) {
            $output->writeln(\sprintf('cancelled unpaid: %d', $stale));
        }

        if ([] !== $round['failures']) {
            $output->writeln(\sprintf('provider did not answer: %s', implode('; ', $round['failures'])));
        }

        $refunds = $this->payments->refundAsked();
        if ([] !== $refunds['refunded']) {
            $output->writeln(\sprintf('refunded: %s', implode(', ', $refunds['refunded'])));
        }
        if ([] !== $refunds['failures']) {
            $output->writeln(\sprintf('refund refused: %s', implode('; ', $refunds['failures'])));
        }

        $closings = $this->closings->round();
        if ([] !== $closings['sent']) {
            $output->writeln(\sprintf('closing receipts: %s', implode(', ', $closings['sent'])));
        }
        if ([] !== $closings['failures']) {
            $output->writeln(\sprintf('closing receipt refused: %s', implode('; ', $closings['failures'])));
        }

        return [] === $round['failures'] && [] === $refunds['failures'] && [] === $closings['failures'] ? Command::SUCCESS : Command::FAILURE;
    }
}

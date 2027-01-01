<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Command;

use AdzerCMS\Contracts\Schedule\Scheduled;
use AdzerCMS\Core\Confirmation\Confirmations;
use AdzerCMS\Core\Confirmation\ConfirmationService;
use AdzerCMS\Core\Journal\Retention;
use AdzerCMS\Core\Kernel;
use AdzerCMS\Core\Notice\Journal;
use AdzerCMS\Core\Repository\TextPlaceRepository;
use AdzerCMS\Core\Session\Logins;
use AdzerCMS\Core\Upload\Uploads;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Routing\RouterInterface;

#[AsCommand(name: 'adzercms:sweep', description: 'Core cleanup: expired logins of the registry, notices and journal entries past their terms, expired confirmations, uploads past their term, places of texts on pages that are gone, cache builds of former module sets, expired items of the cache pools; applies mail changes past their delay')]
#[Scheduled('15 4 * * *')]
final class SweepCommand
{
    public function __construct(
        private readonly Logins $logins,
        private readonly Journal $journal,
        private readonly Retention $changelog,
        private readonly Confirmations $confirmations,
        private readonly ConfirmationService $changes,
        private readonly Uploads $uploads,
        private readonly TextPlaceRepository $places,
        private readonly RouterInterface $router,
        #[Autowire(service: 'kernel')]
        private readonly Kernel $kernel,
        #[Autowire(service: 'console.command.cache_pool_prune')]
        private readonly Command $prune,
    ) {
    }

    public function __invoke(OutputInterface $output): int
    {
        $output->writeln(\sprintf('logins removed: %d', $this->logins->sweep()));
        $output->writeln(\sprintf('notices removed: %d', $this->journal->sweep()));
        $output->writeln(\sprintf('journal entries removed: %d', $this->changelog->sweep()));
        $output->writeln(\sprintf('confirmations removed: %d', $this->confirmations->sweep()));
        $output->writeln(\sprintf('mail changes applied: %d', $this->changes->applyDelayed()));
        $output->writeln(\sprintf('uploads removed: %d', $this->uploads->sweep()));
        $output->writeln(\sprintf('places of texts removed: %d', $this->places->sweep(array_keys($this->router->getRouteCollection()->all()))));

        $current = $this->kernel->currentBuilds();
        $builds = 0;
        foreach ($this->kernel->otherBuilds() as $former) {
            $builds += \count($former->retire(...$current));
        }
        $output->writeln(\sprintf('cache builds removed: %d', $builds));
        $assets = $this->kernel->strayAssets();
        (new Filesystem())->remove($assets);
        $output->writeln(\sprintf('static sets removed: %d', \count($assets)));

        return $this->prune->run(new ArrayInput([]), $output);
    }
}

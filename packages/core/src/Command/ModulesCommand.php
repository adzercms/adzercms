<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Command;

use AdzerCMS\Contracts\Schedule\Scheduled;
use AdzerCMS\Core\Entity\ModuleOperation;
use AdzerCMS\Core\Kernel;
use AdzerCMS\Core\Module\Catalog;
use AdzerCMS\Core\Module\Composition;
use AdzerCMS\Core\Module\Execution;
use AdzerCMS\Core\Module\Handover;
use AdzerCMS\Core\Module\OperationState;
use AdzerCMS\Core\Repository\ModuleOperationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Lock\LockFactory;
use Symfony\Contracts\Translation\TranslatorInterface;

#[AsCommand(name: 'adzercms:modules', description: 'Modules: applies operations of the admin panel and snapshots the module catalog of its Composer repositories with verified marks once a day')]
#[Scheduled('* * * * *')]
final class ModulesCommand
{
    private const LOCK = 'adzercms.modules';

    public function __construct(
        private readonly Catalog $catalog,
        private readonly Execution $execution,
        private readonly Handover $handover,
        private readonly ModuleOperationRepository $queue,
        private readonly EntityManagerInterface $em,
        private readonly LockFactory $locks,
        private readonly TranslatorInterface $translator,
        #[Autowire(service: 'kernel')]
        private readonly Kernel $kernel,
    ) {
    }

    public function __invoke(
        OutputInterface $output,
        #[Option('Operation the process goes on with after its Composer command')] int $resume = 0,
        #[Option('Tree of HEAD the copy of the operation was made from')] string $committed = '',
        #[Option('Exit code of the Composer command')] int $code = 0,
        #[Option('Operation the process records the outcome of')] int $finished = 0,
        #[Option('File with the refusal of the finished operation, none for a done one')] string $refusal = '',
    ): int {
        if (0 !== $resume || 0 !== $finished) {
            $operation = $this->queue->find($resume ?: $finished);
            if (OperationState::Running !== $operation?->getState()) {
                $output->writeln(\sprintf('operation %d is not running', $resume ?: $finished));

                return Command::FAILURE;
            }
            if (0 !== $resume) {
                $this->handover->report($resume, $this->execution->resume($operation, $committed, $code));

                return Command::SUCCESS;
            }
            $this->finish($operation, '' === $refusal ? null : (string) file_get_contents($refusal));
            if ('' !== $refusal) {
                unlink($refusal);
            }

            return $this->snapshot($output);
        }

        $lock = $this->locks->createLock(self::LOCK);
        if (!$lock->acquire()) {
            return Command::SUCCESS;
        }

        $current = $this->kernel->builds()->current();
        foreach ($this->queue->inState(OperationState::Running) as $interrupted) {
            $interrupted->finish($interrupted->transferred($current) ? null : $this->translator->trans('core.module.refusal.interrupted'));
        }
        $this->em->flush();

        $operation = $this->queue->next();
        if (null !== $operation) {
            $operation->start();
            $this->em->flush();
            $outcome = $this->execution->apply($operation);
            if ($outcome instanceof Composition) {
                $this->handover->hand($outcome, (int) $operation->getId());

                return Command::SUCCESS;
            }
            $this->finish($operation, $outcome);
        }

        return $this->snapshot($output);
    }

    private function finish(ModuleOperation $operation, ?string $refusal): void
    {
        $operation->finish($refusal);
        $this->em->flush();
    }

    private function snapshot(OutputInterface $output): int
    {
        $down = $this->catalog->due() ? $this->catalog->refresh() : [];
        foreach ($down as $address) {
            $output->writeln(\sprintf('unavailable: %s', $address));
        }

        return [] === $down ? Command::SUCCESS : Command::FAILURE;
    }
}

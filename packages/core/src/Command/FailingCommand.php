<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Command;

use AdzerCMS\Core\Kernel;
use AdzerCMS\Core\Site\PageCheck;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;

#[AsCommand(name: 'adzercms:failing', description: 'Asks the home page, the login page and a page of each page route from the current build of the instance and writes the routes answered with a server error to the file; a module set without a build writes no file')]
final readonly class FailingCommand
{
    public function __construct(
        #[Autowire(service: 'kernel')]
        private Kernel $kernel,
        private PageCheck $pages,
    ) {
    }

    public function __invoke(#[Argument('File of the routes, one on a line')] string $file): int
    {
        if (null === $this->kernel->cacheBuild()) {
            return Command::SUCCESS;
        }

        (new Filesystem())->dumpFile($file, implode("\n", array_keys($this->pages->failing())));

        return Command::SUCCESS;
    }
}

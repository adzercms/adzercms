<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Command;

use AdzerCMS\Core\Site\PageCheck;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Filesystem\Filesystem;

#[AsCommand(name: 'adzercms:failing', description: 'Asks the home page, the login page and a page of each page route from the instance and writes the routes answered with a server error to the file')]
final readonly class FailingCommand
{
    public function __construct(private PageCheck $pages)
    {
    }

    public function __invoke(#[Argument('File of the routes, one on a line')] string $file): int
    {
        (new Filesystem())->dumpFile($file, implode("\n", array_keys($this->pages->failing())));

        return Command::SUCCESS;
    }
}

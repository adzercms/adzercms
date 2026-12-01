<?php

declare(strict_types=1);

namespace AdzerCMS\Admin\Tests\Fixture;

use AdzerCMS\Core\Module\Sources;
use PhpTuf\ComposerStager\API\Path\Value\PathInterface;
use PhpTuf\ComposerStager\API\Process\Service\ComposerProcessRunnerInterface;
use PhpTuf\ComposerStager\API\Process\Service\OutputCallbackInterface;
use PhpTuf\ComposerStager\API\Process\Service\ProcessInterface;

final readonly class LocalBase implements ComposerProcessRunnerInterface
{
    private const REPOSITORY = 'file://'.__DIR__.'/base';

    public function __construct(private ComposerProcessRunnerInterface $composer)
    {
    }

    public function run(
        array $command,
        ?PathInterface $cwd = null,
        array $env = [],
        ?OutputCallbackInterface $callback = null,
        int $timeout = ProcessInterface::DEFAULT_TIMEOUT,
    ): void {
        $this->composer->run(array_map(static fn (string $argument): string => str_replace(Sources::BASE, self::REPOSITORY, $argument), $command), $cwd, $env, $callback, $timeout);
    }
}

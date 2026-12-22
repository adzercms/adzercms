<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Module;

use AdzerCMS\Core\Kernel;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class Relay implements Handover
{
    public function __construct(
        #[Autowire(service: 'kernel')]
        private Kernel $kernel,
    ) {
    }

    public function hand(Composition $composition, int $operation): never
    {
        $this->kernel->shutdown();
        chdir($composition->root);
        pcntl_exec(self::SCRIPT, [(string) $operation, $composition->committed, $composition->output, ...$composition->command], [...getenv(), ...$composition->environment, 'PHP_BINARY' => \PHP_BINARY]);

        throw new \RuntimeException(\sprintf('process of the Composer command is not started: %s', pcntl_strerror(pcntl_get_last_error())));
    }
}

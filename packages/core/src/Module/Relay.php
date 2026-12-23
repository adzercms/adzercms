<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Module;

use AdzerCMS\Core\Kernel;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class Relay implements Handover
{
    private const INTERPRETER = 'bin/php';
    private const CONSOLE = ['bin/console', 'adzercms:modules'];
    private const REFUSAL = '/var/refusal.log';

    public function __construct(
        #[Autowire(service: 'kernel')]
        private Kernel $kernel,
    ) {
    }

    public function hand(Composition $composition, int $operation): never
    {
        $this->replace($composition->root, self::SCRIPT, [(string) $operation, $composition->committed, $composition->output, ...$composition->command], $composition->environment);
    }

    public function report(int $operation, ?string $refusal): never
    {
        $root = $this->kernel->getProjectDir();
        $file = null === $refusal ? '' : $root.self::REFUSAL;
        if (null !== $refusal) {
            file_put_contents($file, $refusal);
        }
        $this->replace($root, self::INTERPRETER, [...self::CONSOLE, '--finished='.$operation, '--refusal='.$file]);
    }

    /**
     * @param list<string>          $arguments
     * @param array<string, string> $environment
     */
    private function replace(string $root, string $program, array $arguments, array $environment = []): never
    {
        $this->kernel->shutdown();
        chdir($root);
        pcntl_exec($program, $arguments, [...getenv(), ...$environment, 'PHP_BINARY' => \PHP_BINARY]);

        throw new \RuntimeException(\sprintf('process %s is not started: %s', $program, pcntl_strerror(pcntl_get_last_error())));
    }
}

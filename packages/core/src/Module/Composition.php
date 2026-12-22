<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Module;

final readonly class Composition
{
    /**
     * @param resource              $queue
     * @param list<string>          $command
     * @param array<string, string> $environment
     */
    public function __construct(
        public mixed $queue,
        public string $root,
        public string $committed,
        public string $output,
        public array $command,
        public array $environment,
    ) {
    }
}

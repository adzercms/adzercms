<?php

declare(strict_types=1);

namespace AdzerCMS\Admin\Tests\Fixture;

use AdzerCMS\Core\Module\Composition;
use AdzerCMS\Core\Module\Handover;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

final readonly class Relayed implements Handover
{
    /** @param \Closure(array<string, string>): mixed $console */
    public function __construct(private \Closure $console)
    {
    }

    public function hand(Composition $composition, int $operation): void
    {
        $files = new Filesystem();
        $files->symlink(__DIR__.'/entry', $composition->root.'/bin/php');
        (new Process([self::SCRIPT, (string) $operation, $composition->committed, $composition->output, ...$composition->command], $composition->root, $composition->environment, timeout: null))->mustRun();
        $files->remove($composition->root.'/bin/php');
        $options = [];
        foreach (file($composition->root.'/var/resumed', \FILE_IGNORE_NEW_LINES) ?: [] as $argument) {
            [$option, $value] = explode('=', $argument, 2) + [1 => ''];
            $options[$option] = $value;
        }

        ($this->console)($options);
    }

    public function report(int $operation, ?string $refusal): void
    {
        $file = null === $refusal ? '' : (new Filesystem())->tempnam(sys_get_temp_dir(), 'adzercms-refusal-');
        if ('' !== $file) {
            file_put_contents($file, $refusal);
        }

        ($this->console)(['--finished' => (string) $operation, '--refusal' => $file]);
    }
}

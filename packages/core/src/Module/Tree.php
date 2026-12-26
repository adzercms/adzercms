<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Module;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Build\Builds;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

use function Symfony\Component\Translation\t;

final readonly class Tree
{
    public const TIMEOUT = 1800;

    private const PREPARE = __DIR__.'/../../bin/adzercms-prepare';
    private const INSTALLED = '--installed';
    private const FAILING = __DIR__.'/../../bin/adzercms-failing';
    private const ROUTES = '/var/failing';
    private const SELECTOR = __DIR__.'/../../bin/adzercms-selection';
    private const BUILD = __DIR__.'/../../bin/adzercms-build';
    private const ADOPT = 'vendor/bin/adzercms-adopt';
    private const ADOPTED = '/live/adopt';
    private const RETURN = '--return';
    private const PRUNE = ['bin/php', 'bin/console', 'adzercms:cache', '--prune'];
    private const PREVIEW = '--preview';
    private const SHARED = '.env';
    private const LOCAL = '.env.local';
    private const LOADED = 'SYMFONY_DOTENV_VARS';
    private const DEBUG = 'APP_DEBUG';
    private const LOCKS = '/var/lock/';
    private const QUEUE = 'queue';
    private const DESCRIPTORS = '/proc/self/fd/';
    private const HELD = ['refresh', 'entry', 'serve', 'served'];
    public const ENTERED = 'adzercms.entry';
    public const COVERED = 'ADZERCMS_ENTRY';
    private const REFRESHED = 'ADZERCMS_REFRESHED';
    private const LITERAL = ':(literal)';
    private const HOOK = ['git', 'hook', 'run', '--ignore-missing'];
    private const UNHOOKED = ['-c', 'core.hooksPath=/dev/null', '-c', 'hook.post-commit.enabled=false'];

    /** @param list<string> $prune */
    public function __construct(
        #[Autowire('%kernel.project_dir%')]
        public string $root,
        private string $prepare = self::PREPARE,
        private string $selector = self::SELECTOR,
        private string $build = self::BUILD,
        private string $adopt = self::ADOPT,
        private array $prune = self::PRUNE,
    ) {
    }

    /** @return array<string, string>|string */
    public function selection(string $directory, string ...$enabled): array|string
    {
        $process = new Process([\PHP_BINARY, $this->selector, ...array_values($enabled)], $directory, null, null, self::TIMEOUT);
        if (0 !== $process->run()) {
            return trim($process->getErrorOutput()."\n".$process->getOutput());
        }

        $selection = [];
        foreach (array_filter(explode("\n", $process->getOutput())) as $line) {
            [$name, $value] = explode('=', $line, 2) + [1 => ''];
            $selection[$name] = $value;
        }

        return $selection;
    }

    public function refusal(string ...$selected): ?Refusal
    {
        $changed = $this->changed();
        if ([] !== $changed) {
            return new Refusal(t('core.module.refusal.uncommitted', ['paths' => implode(', ', $changed)]));
        }
        $local = null === $this->top() ? [] : array_filter($selected, fn (string $name): bool => [] !== self::defining($this->lines(self::LOCAL), $name));

        return [] === $local ? null : new Refusal(t('core.module.refusal.local', ['names' => implode(', ', $local)]));
    }

    /**
     * @param array<string, string>                      $environment
     * @param \Closure(): (array<string, string>|string) $stage
     * @param \Closure(): void                           $transfer
     * @param \Closure(): void                           $return
     */
    public function refresh(string $subject, array $environment, string $copy, \Closure $stage, \Closure $transfer, \Closure $return, ?string $committed = null): Refusal|string|null
    {
        $composed = null !== $committed;
        $queue = $composed ? $this->taken() : $this->take();
        if (null === $queue) {
            return new Refusal(t('core.module.refusal.interrupted'));
        }

        try {
            $committed ??= $this->committed();
            $selection = $stage();
            if (\is_string($selection)) {
                return $selection;
            }
            $environment += [Builds::ENV => Builds::fresh()];
            $sets = [] === $selection ? [] : [implode(' ', array_map(static fn (string $name, string $value): string => $name.'='.$value, array_keys($selection), $selection))];
            $failure = $this->run([$this->prepare, ...($composed ? [self::INSTALLED] : []), $copy, ...$sets], $environment) ?? $this->run([self::FAILING, $copy.self::ROUTES], $environment);
            if (null !== $failure) {
                return $failure;
            }

            $locks = array_map($this->lock(...), self::HELD);
            try {
                $outcome = $committed === $this->committed() ? $this->refusal(...array_keys($selection)) : new Refusal(t('core.module.refusal.moved'));
                $outcome ??= $this->exchange($subject, $environment, $selection, $sets, $copy, $transfer, $return);
            } finally {
                array_map(fclose(...), array_reverse($locks));
            }

            if (null !== $outcome) {
                return $outcome;
            }
            $failure = $this->run($this->prune, $environment);
            if ($committed !== $this->committed()) {
                $this->run([...self::HOOK, 'post-commit'], [self::COVERED => false, self::REFRESHED => $this->real()]);
            }

            return $failure;
        } finally {
            flock($queue, \LOCK_UN);
            fclose($queue);
        }
    }

    public function awaited(): bool
    {
        $closing = @fopen($this->root.self::LOCKS.self::HELD[0], 'c');

        return false !== $closing && !flock($closing, \LOCK_SH | \LOCK_NB);
    }

    /** @return resource */
    public function take()
    {
        $entered = $GLOBALS[self::ENTERED] ?? null;
        if (\is_resource($entered)) {
            flock($entered, \LOCK_UN);
        }

        return $this->lock(self::QUEUE);
    }

    /** @return resource|null */
    private function taken()
    {
        $lock = realpath($this->root.self::LOCKS.self::QUEUE);
        $descriptor = array_find(glob(self::DESCRIPTORS.'*') ?: [], static fn (string $descriptor): bool => false !== $lock && $lock === @readlink($descriptor));

        return null === $descriptor ? null : (fopen('php://fd/'.basename($descriptor), 'c') ?: null);
    }

    /** @param array<string, string> $selection */
    public function preview(array $selection): ?string
    {
        return $this->run([$this->build, self::PREVIEW], $selection);
    }

    /**
     * @param array<string, string> $environment
     * @param array<string, string> $selection
     * @param list<string>          $sets
     * @param \Closure(): void      $transfer
     * @param \Closure(): void      $return
     */
    private function exchange(string $subject, array $environment, array $selection, array $sets, string $copy, \Closure $transfer, \Closure $return): ?string
    {
        $failure = null;
        $done = false;

        try {
            $transfer();
            $changed = $this->changed();
            $failure = $this->run([Path::makeAbsolute($this->adopt, $copy), $copy, ...$sets], $environment);
            if (null === $failure) {
                $this->choose($selection);
                $failure = null === $this->top() ? null : $this->commit($subject, [...$changed, ...([] === $selection ? [] : [self::SHARED])]);
            }
            $done = null === $failure;
        } finally {
            $unreturned = $done ? null : $this->giveBack($environment, $copy, $return);
        }

        return null === $unreturned ? $failure : trim($failure."\n".$unreturned);
    }

    /**
     * @param array<string, string> $environment
     * @param \Closure(): void      $return
     */
    private function giveBack(array $environment, string $copy, \Closure $return): ?string
    {
        $failure = is_file($copy.self::ADOPTED) ? $this->run(['sh', $copy.self::ADOPTED, self::RETURN, $copy], $environment) : null;
        $return();
        if (null !== $this->top()) {
            $this->git('reset', '--quiet', '--', '.')->mustRun();
        }

        return $failure;
    }

    /**
     * @param list<string>                $command
     * @param array<string, string|false> $environment
     */
    private function run(array $command, array $environment): ?string
    {
        $process = $this->process($command, ['PHP_BINARY' => \PHP_BINARY, self::COVERED => $this->root, ...$environment]);

        $output = '';
        try {
            $process->run(static function (string $type, string $buffer) use (&$output): void {
                $output .= $buffer;
            });
        } catch (ProcessTimedOutException $timeout) {
            return trim($output."\n".$timeout->getMessage());
        }

        return $process->isSuccessful() ? null : trim($output);
    }

    /** @return resource */
    private function lock(string $name)
    {
        (new Filesystem())->mkdir($this->root.self::LOCKS);
        $lock = fopen($this->root.self::LOCKS.$name, 'c');

        return false !== $lock && flock($lock, \LOCK_EX) ? $lock : throw new \RuntimeException(\sprintf('lock %s of the instance is not taken', $name));
    }

    /** @param array<string, string> $selection */
    private function choose(array $selection): void
    {
        if ([] === $selection) {
            return;
        }
        $file = null === $this->top() ? self::LOCAL : self::SHARED;
        $lines = $this->lines($file);

        foreach ($selection as $name => $value) {
            $defining = self::defining($lines, $name);
            foreach (\array_slice($defining, 1) as $repeated) {
                unset($lines[$repeated]);
            }
            $lines[$defining[0] ?? (array_key_last($lines) ?? -1) + 1] = $name.'='.$value;
        }

        (new Filesystem())->dumpFile($this->root.'/'.$file, implode("\n", $lines)."\n");
    }

    /** @return array<int, string> */
    private function lines(string $file): array
    {
        $path = $this->root.'/'.$file;

        return is_file($path) ? file($path, \FILE_IGNORE_NEW_LINES) ?: [] : [];
    }

    /**
     * @param array<int, string> $lines
     *
     * @return list<int>
     */
    private static function defining(array $lines, string $name): array
    {
        return array_keys(preg_grep('/^\s*(?:export\s+)?'.preg_quote($name, '/').'=/', $lines) ?: []);
    }

    /** @return list<string> */
    private function changed(): array
    {
        $top = $this->top();
        if (null === $top) {
            return [];
        }
        $real = $this->real();
        $prefix = $real === $top ? 0 : \strlen($real) - \strlen(rtrim($top, '/'));
        $status = $this->git('status', '--porcelain', '-z', '--no-renames', '--untracked-files=all', '--', '.');
        $status->mustRun();

        return array_map(
            static fn (string $entry): string => substr($entry, 3 + $prefix),
            array_values(array_filter(explode("\0", $status->getOutput()), static fn (string $entry): bool => '' !== $entry)),
        );
    }

    /** @param list<string> $paths */
    private function commit(string $subject, array $paths): ?string
    {
        $specs = array_map(static fn (string $path): string => self::LITERAL.$path, array_values(array_unique($paths)));
        if ([] === $specs) {
            return null;
        }
        $added = $this->git('add', '--all', '--', ...$specs);
        if (0 !== $added->run()) {
            return trim($added->getErrorOutput());
        }
        if (0 === $this->git('diff', '--cached', '--quiet', '--', ...$specs)->run()) {
            return null;
        }
        $refreshed = [self::REFRESHED => $this->real()];

        return $this->run([...self::HOOK, 'pre-commit'], $refreshed)
            ?? $this->run(['git', ...self::UNHOOKED, 'commit', '--no-verify', '--quiet', '--message', $subject, '--', ...$specs], $refreshed);
    }

    public function committed(): string
    {
        if (null === $this->top()) {
            return '';
        }
        $tree = $this->git('rev-parse', '--verify', '--quiet', 'HEAD:./');
        $tree->run();

        return trim($tree->getOutput());
    }

    private function git(string ...$arguments): Process
    {
        return $this->process(['git', ...array_values($arguments)], []);
    }

    /**
     * @param list<string>                $command
     * @param array<string, string|false> $environment
     */
    private function process(array $command, array $environment): Process
    {
        $loaded = array_filter(explode(',', Selection::environment(self::LOADED)));

        return new Process($command, $this->root, [...array_fill_keys([...$loaded, self::LOADED, self::DEBUG], false), ...$environment], null, self::TIMEOUT);
    }

    private function top(): ?string
    {
        for ($directory = $this->real();; $directory = \dirname($directory)) {
            if (is_file($directory.'/.git') || is_file($directory.'/.git/HEAD')) {
                return $directory;
            }
            if (\dirname($directory) === $directory) {
                return null;
            }
        }
    }

    private function real(): string
    {
        return realpath($this->root) ?: $this->root;
    }
}

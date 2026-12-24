<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Module;

use AdzerCMS\Contracts\Refusal;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;
use Symfony\Component\Process\Exception\ExceptionInterface;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

final readonly class Staging
{
    private const STAGE = '/var/stage';
    private const PREVIOUS = '/var/previous';
    private const OUTPUT = '/var/stage.log';
    private const COPY = __DIR__.'/../../bin/adzercms-copy';
    private const VENDOR = '--vendor';
    private const COMPOSER = 'composer';
    private const LIMIT = 'timeout';
    private const OPTIONS = ['--no-scripts', '--no-interaction', '--no-progress'];
    private const ENTRY_OPTIONS = ['--no-plugins', '--no-interaction'];
    private const MANIFEST = '/composer.json';
    private const INSTALLED = '/vendor/composer/installed.json';

    public function __construct(
        private Tree $tree,
        private Catalog $catalog,
        #[Autowire('%adzercms.files_dir%')]
        private string $files,
        private ?string $composer = null,
    ) {
    }

    /**
     * @param array<string, string>                            $environment
     * @param \Closure(string): (array<string, string>|string) $selection
     */
    public function run(string $subject, array $environment, \Closure $selection): Refusal|string|null
    {
        return $this->refresh($subject, $environment, function (string $stage) use ($selection): array|string {
            $this->copy();

            return $selection($stage);
        });
    }

    /**
     * @param list<string> $selected
     *
     * @return list<string>
     */
    public function orphaned(string $removed, array $selected): array
    {
        $manifest = self::decoded($this->tree->root.self::MANIFEST);
        $requires = [];
        foreach (self::section(self::decoded($this->tree->root.self::INSTALLED), 'packages') as $package) {
            if (\is_array($package) && \is_string($package['name'] ?? null)) {
                $requires[$package['name']] = array_keys(self::section($package, 'require'));
            }
        }

        $held = [$removed => true];
        $queue = [...array_keys(self::section($manifest, 'require')), ...array_keys(self::section($manifest, 'require-dev'))];
        while (null !== $package = array_shift($queue)) {
            if (!isset($held[$package])) {
                $held[$package] = true;
                array_push($queue, ...$requires[$package] ?? []);
            }
        }

        return array_values(array_diff(array_intersect($selected, array_keys($requires)), array_keys($held)));
    }

    /**
     * @param list<string>          $command
     * @param array<string, string> $environment
     * @param list<string>          $required
     */
    public function compose(array $command, array $environment, array $required = []): Composition|string
    {
        $composer = $this->composer ?? (new ExecutableFinder())->find(self::COMPOSER);
        if (null === $composer) {
            return \sprintf('%s is not in PATH', self::COMPOSER);
        }

        $queue = $this->tree->take();
        $committed = $this->tree->committed();
        $stage = $this->tree->root.self::STAGE;
        try {
            $this->copy();
            $this->enter($composer, $stage);
            if ([] !== $required) {
                $this->execute([\PHP_BINARY, $composer, 'require', '--no-update', ...$required, ...self::OPTIONS], $stage, $environment);
            }

            return new Composition(
                $queue,
                $this->tree->root,
                $committed,
                $this->tree->root.self::OUTPUT,
                [self::LIMIT, (string) Tree::TIMEOUT, \PHP_BINARY, $composer, '--working-dir='.$stage, ...$command, ...self::OPTIONS],
                $environment,
            );
        } catch (ExceptionInterface $failure) {
            $this->clean();

            return $failure->getMessage();
        }
    }

    /**
     * @param array<string, string>                            $environment
     * @param \Closure(string): (array<string, string>|string) $selection
     */
    public function resume(string $subject, string $committed, int $code, array $environment, \Closure $selection): Refusal|string|null
    {
        $file = $this->tree->root.self::OUTPUT;
        $output = is_file($file) ? trim((string) file_get_contents($file)) : '';
        (new Filesystem())->remove($file);

        return $this->refresh($subject, $environment, 0 === $code ? $selection : static fn (): string => '' === $output ? \sprintf('Composer exited with code %d', $code) : $output, $committed);
    }

    /**
     * @param array<string, string>                            $environment
     * @param \Closure(string): (array<string, string>|string) $selection
     */
    private function refresh(string $subject, array $environment, \Closure $selection, ?string $committed = null): Refusal|string|null
    {
        $stage = $this->tree->root.self::STAGE;

        try {
            $outcome = $this->tree->refresh(
                $subject,
                $environment,
                $stage,
                static fn (): array|string => $selection($stage),
                fn () => $this->move($stage, $this->tree->root),
                fn () => $this->move($this->tree->root.self::PREVIOUS, $this->tree->root),
                $committed,
            );
        } catch (ExceptionInterface $failure) {
            $outcome = $failure->getMessage();
        }
        $this->clean();

        return $outcome;
    }

    private function copy(): void
    {
        $this->clean();
        $this->move($this->tree->root, $this->tree->root.self::STAGE, self::VENDOR);
        $this->move($this->tree->root, $this->tree->root.self::PREVIOUS);
    }

    private function move(string $from, string $to, string ...$options): void
    {
        $excluded = Path::isBasePath($this->tree->root, $this->files) ? [Path::makeRelative($this->files, $this->tree->root)] : [];
        $this->execute([self::COPY, ...array_values($options), $from, $to, ...$excluded]);
    }

    private function enter(string $composer, string $stage): void
    {
        $repositories = [];
        foreach (self::section(self::decoded($stage.self::MANIFEST), 'repositories') as $key => $repository) {
            $repositories[\is_array($repository) && \is_string($repository['name'] ?? null) ? $repository['name'] : $key] = \is_array($repository) ? array_diff_key($repository, ['name' => true]) : $repository;
        }
        $entered = array_filter(array_keys($repositories), static fn (int|string $name): bool => Sources::entry((string) $name));
        $entries = $this->catalog->entries();
        if (\count($entered) === \count($entries) && \array_slice($repositories, -\count($entries)) === $entries) {
            return;
        }

        foreach ($entered as $name) {
            $this->execute([\PHP_BINARY, $composer, 'repo', 'remove', (string) $name, ...self::ENTRY_OPTIONS], $stage);
        }
        foreach ($entries as $name => $entry) {
            $this->execute([\PHP_BINARY, $composer, 'repo', 'add', $name, json_encode($entry, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES), '--append', ...self::ENTRY_OPTIONS], $stage);
        }
    }

    /** @return array<mixed> */
    private static function decoded(string $file): array
    {
        $decoded = is_file($file) ? json_decode((string) file_get_contents($file), true) : [];

        return \is_array($decoded) ? $decoded : [];
    }

    /**
     * @param array<mixed> $document
     *
     * @return array<mixed>
     */
    private static function section(array $document, string $key): array
    {
        return \is_array($document[$key] ?? null) ? $document[$key] : [];
    }

    private function clean(): void
    {
        $this->execute(['rm', '-rf', $this->tree->root.self::STAGE, $this->tree->root.self::PREVIOUS]);
    }

    /**
     * @param list<string>          $command
     * @param array<string, string> $environment
     */
    private function execute(array $command, ?string $directory = null, array $environment = []): void
    {
        (new Process($command, $directory ?? $this->tree->root, $environment, null, Tree::TIMEOUT))->mustRun();
    }
}

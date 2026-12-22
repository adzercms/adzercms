<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Module;

use AdzerCMS\Contracts\Refusal;
use PhpTuf\ComposerStager\API\Core\BeginnerInterface;
use PhpTuf\ComposerStager\API\Core\CleanerInterface;
use PhpTuf\ComposerStager\API\Core\CommitterInterface;
use PhpTuf\ComposerStager\API\Exception\ExceptionInterface;
use PhpTuf\ComposerStager\API\Finder\Service\ExecutableFinderInterface;
use PhpTuf\ComposerStager\API\Path\Factory\PathFactoryInterface;
use PhpTuf\ComposerStager\API\Path\Factory\PathListFactoryInterface;
use PhpTuf\ComposerStager\API\Path\Value\PathInterface;
use PhpTuf\ComposerStager\API\Process\Service\ComposerProcessRunnerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;

final readonly class Staging
{
    private const STAGE = 'var/stage';
    private const PREVIOUS = 'var/previous';
    private const OUTPUT = 'var/stage.log';
    private const EXCLUDED = __DIR__.'/../../config/stage.exclude';
    private const ADOPTED = 'vendor';
    private const LIMIT = 'timeout';
    private const OPTIONS = ['--no-scripts', '--no-interaction', '--no-progress'];
    private const ENTRY_OPTIONS = ['--no-plugins', '--no-interaction'];
    private const MANIFEST = 'composer.json';

    public function __construct(
        private Tree $tree,
        private BeginnerInterface $beginner,
        private CommitterInterface $committer,
        private CleanerInterface $cleaner,
        private ComposerProcessRunnerInterface $composer,
        private ExecutableFinderInterface $executables,
        private Sources $sources,
        private PathFactoryInterface $paths,
        private PathListFactoryInterface $lists,
        #[Autowire('%adzercms.files_dir%')]
        private string $files,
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
     * @param list<string>          $command
     * @param array<string, string> $environment
     */
    public function compose(array $command, array $environment): Composition|string
    {
        $queue = $this->tree->take();
        $committed = $this->tree->committed();
        $stage = $this->path(self::STAGE);
        try {
            $this->copy();
            $this->enter($stage);

            return new Composition(
                $queue,
                $this->tree->root,
                $committed,
                $this->path(self::OUTPUT)->absolute(),
                [self::LIMIT, (string) Tree::TIMEOUT, \PHP_BINARY, $this->executables->find('composer'), '--working-dir='.$stage->absolute(), ...$command, ...self::OPTIONS],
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
        $file = $this->path(self::OUTPUT)->absolute();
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
        $active = $this->path();
        $stage = $this->path(self::STAGE);
        $unmoved = $this->lists->create(...$this->excluded(), ...[self::ADOPTED]);

        try {
            $outcome = $this->tree->refresh($subject, $environment, $stage->absolute(), static fn (): array|string => $selection($stage->absolute()), function () use ($active, $stage, $unmoved): void {
                $this->committer->commit($stage, $active, $unmoved, timeout: Tree::TIMEOUT);
            }, function () use ($active, $unmoved): void {
                $this->committer->commit($this->path(self::PREVIOUS), $active, $unmoved, timeout: Tree::TIMEOUT);
            }, $committed);
        } catch (ExceptionInterface $failure) {
            $outcome = $failure->getMessage();
        }
        $this->clean();

        return $outcome;
    }

    private function path(string $path = ''): PathInterface
    {
        $active = $this->paths->create($this->tree->root);

        return '' === $path ? $active : $this->paths->create($path, $active);
    }

    /** @return list<string> */
    private function excluded(): array
    {
        return [...file(self::EXCLUDED, \FILE_IGNORE_NEW_LINES | \FILE_SKIP_EMPTY_LINES) ?: [], ...Path::isBasePath($this->tree->root, $this->files) ? [Path::makeRelative($this->files, $this->tree->root)] : []];
    }

    private function copy(): void
    {
        $this->clean();
        $active = $this->path();
        $excluded = $this->excluded();
        $this->beginner->begin($active, $this->path(self::STAGE), $this->lists->create(...$excluded), timeout: Tree::TIMEOUT);
        $this->beginner->begin($active, $this->path(self::PREVIOUS), $this->lists->create(...$excluded, ...[self::ADOPTED]), timeout: Tree::TIMEOUT);
    }

    private function enter(PathInterface $stage): void
    {
        $manifest = json_decode((string) file_get_contents($stage->absolute().'/'.self::MANIFEST), true);
        $repositories = \is_array($manifest) && \is_array($manifest['repositories'] ?? null) ? $manifest['repositories'] : [];
        foreach ($repositories as $key => $repository) {
            $name = \is_string($key) ? $key : (\is_array($repository) ? $repository['name'] ?? null : null);
            if (\is_string($name) && Sources::entry($name)) {
                $this->composer->run(['repo', 'remove', $name, ...self::ENTRY_OPTIONS], $stage, timeout: Tree::TIMEOUT);
            }
        }
        foreach ($this->sources->entries() as $name => $entry) {
            $this->composer->run(['repo', 'add', $name, json_encode($entry, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES), '--append', ...self::ENTRY_OPTIONS], $stage, timeout: Tree::TIMEOUT);
        }
    }

    private function clean(): void
    {
        $active = $this->path();
        foreach ([self::STAGE, self::PREVIOUS] as $copy) {
            $copy = $this->path($copy);
            if (is_dir($copy->absolute())) {
                $this->cleaner->clean($active, $copy, timeout: Tree::TIMEOUT);
            }
        }
    }
}

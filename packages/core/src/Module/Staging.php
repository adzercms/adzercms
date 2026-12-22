<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Module;

use AdzerCMS\Contracts\Refusal;
use PhpTuf\ComposerStager\API\Core\BeginnerInterface;
use PhpTuf\ComposerStager\API\Core\CleanerInterface;
use PhpTuf\ComposerStager\API\Core\CommitterInterface;
use PhpTuf\ComposerStager\API\Core\StagerInterface;
use PhpTuf\ComposerStager\API\Exception\ExceptionInterface;
use PhpTuf\ComposerStager\API\Path\Factory\PathFactoryInterface;
use PhpTuf\ComposerStager\API\Path\Factory\PathListFactoryInterface;
use PhpTuf\ComposerStager\API\Path\Value\PathInterface;
use PhpTuf\ComposerStager\API\Process\Service\ComposerProcessRunnerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Path;

final readonly class Staging
{
    private const STAGE = 'var/stage';
    private const PREVIOUS = 'var/previous';
    private const EXCLUDED = __DIR__.'/../../config/stage.exclude';
    private const ADOPTED = 'vendor';
    private const OPTIONS = ['--no-scripts', '--no-interaction', '--no-progress'];
    private const ENTRY_OPTIONS = ['--no-plugins', '--no-interaction'];
    private const MANIFEST = 'composer.json';

    public function __construct(
        private Tree $tree,
        private BeginnerInterface $beginner,
        private StagerInterface $stager,
        private CommitterInterface $committer,
        private CleanerInterface $cleaner,
        private ComposerProcessRunnerInterface $composer,
        private Sources $sources,
        private PathFactoryInterface $paths,
        private PathListFactoryInterface $lists,
        #[Autowire('%adzercms.files_dir%')]
        private string $files,
    ) {
    }

    /**
     * @param list<string>                                     $command
     * @param array<string, string>                            $environment
     * @param \Closure(string): (array<string, string>|string) $selection
     */
    public function run(string $subject, array $command, array $environment, \Closure $selection): Refusal|string|null
    {
        $active = $this->paths->create($this->tree->root);
        $stage = $this->paths->create(self::STAGE, $active);
        $previous = $this->paths->create(self::PREVIOUS, $active);
        $excluded = [...file(self::EXCLUDED, \FILE_IGNORE_NEW_LINES | \FILE_SKIP_EMPTY_LINES) ?: [], ...Path::isBasePath($this->tree->root, $this->files) ? [Path::makeRelative($this->files, $this->tree->root)] : []];
        $unmoved = [...$excluded, self::ADOPTED];

        try {
            $outcome = $this->tree->refresh($subject, $environment, $stage->absolute(), function () use ($active, $stage, $previous, $excluded, $unmoved, $command, $selection): array|string {
                $this->clean($active, $stage, $previous);
                $this->beginner->begin($active, $stage, $this->lists->create(...$excluded), timeout: Tree::TIMEOUT);
                $this->beginner->begin($active, $previous, $this->lists->create(...$unmoved), timeout: Tree::TIMEOUT);
                if ([] !== $command) {
                    $this->enter($stage);
                    $this->stager->stage([...$command, ...self::OPTIONS], $active, $stage, timeout: Tree::TIMEOUT);
                }

                return $selection($stage->absolute());
            }, function () use ($active, $stage, $unmoved): void {
                $this->committer->commit($stage, $active, $this->lists->create(...$unmoved), timeout: Tree::TIMEOUT);
            }, function () use ($active, $previous, $unmoved): void {
                $this->committer->commit($previous, $active, $this->lists->create(...$unmoved), timeout: Tree::TIMEOUT);
            });
        } catch (ExceptionInterface $failure) {
            $outcome = $failure->getMessage();
        }
        $this->clean($active, $stage, $previous);

        return $outcome;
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

    private function clean(PathInterface $active, PathInterface ...$copies): void
    {
        foreach ($copies as $copy) {
            if (is_dir($copy->absolute())) {
                $this->cleaner->clean($active, $copy, timeout: Tree::TIMEOUT);
            }
        }
    }
}

<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Photo;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;

final readonly class Renditions
{
    public function __construct(
        #[Autowire('%adzercms.files_dir%')]
        private string $directory,
    ) {
    }

    /** @param \Closure(): string $build */
    public function path(string $place, string $version, string $name, \Closure $build): string
    {
        $path = $this->directory.'/'.$place.'/'.$version.'/'.$name;
        if (!is_file($path)) {
            $this->sweep($place, $version);
            (new Filesystem())->dumpFile($path, $build());
        }

        return $path;
    }

    public function sweep(string $place, ?string $version): void
    {
        (new Filesystem())->remove(array_filter(
            glob($this->directory.'/'.$place.'/*', \GLOB_ONLYDIR) ?: [],
            static fn (string $directory): bool => basename($directory) !== $version,
        ));
    }

    public function drop(string $place, string $name): void
    {
        (new Filesystem())->remove(glob($this->directory.'/'.$place.'/*/'.$name) ?: []);
    }
}

<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Build;

use Symfony\Component\Filesystem\Filesystem;

use function Symfony\Component\Clock\now;

final readonly class Builds
{
    public const ENV = 'APP_BUILD';

    private const SWEPT = 'adzercms.swept';
    private const POINTER = 'build';
    private const LOCK = '.lock';
    private const FLAT = 'flat';
    private const NAME = '/^[\w-]+$/';
    private const SET = '[0-9a-f]{16}';

    public function __construct(private string $root, private string $runtime)
    {
    }

    public static function root(string $base, string $set): string
    {
        return '' === $set ? $base : $base.'_'.$set;
    }

    /** @return list<string> */
    public static function sets(string $base): array
    {
        $roots = preg_grep('~^'.preg_quote($base.'_', '~').self::SET.'$~', glob($base.'_*', \GLOB_ONLYDIR) ?: []) ?: [];

        return [...is_dir($base) ? [''] : [], ...array_values(array_map(static fn (string $root): string => substr($root, \strlen($base) + 1), $roots))];
    }

    /** @return list<string> */
    public static function strays(string $base, string $assets): array
    {
        $strays = [];
        foreach (array_diff(is_dir($assets) ? scandir($assets) ?: [] : [], ['.', '..']) as $entry) {
            if (!is_dir(self::root($base, 1 === preg_match('~^'.self::SET.'$~', $entry) ? $entry : ''))) {
                $strays[] = $assets.'/'.$entry;
            }
        }

        return $strays;
    }

    public static function fresh(): string
    {
        return now()->setTimezone(new \DateTimeZone('UTC'))->format('YmdHis').'-'.getmypid();
    }

    public static function fixed(): ?string
    {
        $build = (string) ($_SERVER[self::ENV] ?? $_ENV[self::ENV] ?? '');

        return '' === $build ? null : self::checked($build);
    }

    public function current(): ?string
    {
        $pointer = $this->root.'/'.self::POINTER;

        return is_file($pointer) ? self::checked(trim((string) file_get_contents($pointer))) : null;
    }

    public function hold(?string $fixed): ?HeldBuild
    {
        while (true) {
            $build = $fixed ?? $this->current();

            if (null === $build) {
                return $this->flat();
            }

            $lock = null === $fixed ? @fopen($this->file($build), 'r') : $this->lock($build);

            if (false === $lock) {
                if ($build !== $this->current()) {
                    continue;
                }

                throw new \RuntimeException(\sprintf('lock of build %s is not opened', $build));
            }

            flock($lock, \LOCK_SH);
            $stat = fstat($lock);

            if (false !== $stat && $stat['nlink'] > 0) {
                // ACMS-CORE-1394
                if (true === ($GLOBALS[self::SWEPT] ?? null)) {
                    ini_set('opcache.validate_timestamps', '0');
                }

                return new HeldBuild($build, $lock);
            }

            fclose($lock);
        }
    }

    private function flat(): ?HeldBuild
    {
        is_dir($this->root) || @mkdir($this->root, recursive: true);
        $lock = @fopen($this->file(self::FLAT), 'c');

        return false !== $lock && flock($lock, \LOCK_SH) ? new HeldBuild(null, $lock) : null;
    }

    public function switchTo(string $build): void
    {
        fclose($this->lock(self::checked($build)));
        (new Filesystem())->dumpFile($this->root.'/'.self::POINTER, $build."\n");
    }

    /** @return list<string> */
    public function prune(): array
    {
        $current = $this->current();

        return null === $current ? [] : $this->remove(array_diff($this->names(), [$current]));
    }

    /** @return list<string> */
    public function retire(self ...$current): array
    {
        $pointed = $this->current();
        $newest = max(['', ...array_map(static fn (self $builds): string => $builds->current() ?? '', $current)]);

        if (null === $pointed || $pointed >= $newest) {
            return [];
        }

        $names = $this->names();
        $removed = $this->remove($names);

        if (\count($removed) === \count($names)) {
            (new Filesystem())->remove([$this->root, $this->runtime]);
        }

        return $removed;
    }

    /** @return list<string> */
    private function names(): array
    {
        return array_values(array_unique(array_map(
            static fn (string $entry): string => str_ends_with($entry, self::LOCK) ? substr($entry, 0, -\strlen(self::LOCK)) : $entry,
            array_diff(scandir($this->root) ?: [], ['.', '..', self::POINTER, self::FLAT.self::LOCK]),
        )));
    }

    /**
     * @param array<string> $names
     *
     * @return list<string>
     */
    private function remove(array $names): array
    {
        $removed = [];
        $flat = $this->lock(self::FLAT);
        $held = !flock($flat, \LOCK_EX | \LOCK_NB);

        foreach ($names as $name) {
            if ($held && !(1 === preg_match(self::NAME, $name) && is_file($this->file($name)))) {
                continue;
            }
            $lock = $this->lock($name);

            if (flock($lock, \LOCK_EX | \LOCK_NB)) {
                (new Filesystem())->remove([$this->root.'/'.$name, $this->runtime.'/'.$name, $this->file($name)]);
                $removed[] = $name;
            }

            fclose($lock);
        }
        fclose($flat);

        sort($removed);

        return $removed;
    }

    /** @return resource */
    private function lock(string $name)
    {
        (new Filesystem())->mkdir($this->root);
        $lock = fopen($this->file($name), 'c');

        return false === $lock ? throw new \RuntimeException(sprintf('lock of build %s is not opened', $name)) : $lock;
    }

    private function file(string $name): string
    {
        return $this->root.'/'.$name.self::LOCK;
    }

    private static function checked(string $build): string
    {
        return 1 === preg_match(self::NAME, $build)
            ? $build
            : throw new \LogicException(sprintf('cache build name "%s" is invalid', $build));
    }
}

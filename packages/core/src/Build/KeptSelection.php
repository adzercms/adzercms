<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Build;

use AdzerCMS\Core\Module\Registry;
use AdzerCMS\Core\Module\Selection;
use Symfony\Component\Filesystem\Filesystem;

final readonly class KeptSelection
{
    /**
     * @param array<string, string> $values
     * @param array<string, mixed>  $manifests
     */
    public function __construct(private array $values, private array $manifests, public ?string $theme = null)
    {
    }

    public static function ofEnvironment(?string $theme = null): self
    {
        $manifests = Registry::manifests();
        $values = [];
        foreach (Registry::of($manifests)->kinds() as $kind) {
            $values[$kind->environment()] = Selection::environment($kind->environment());
        }

        return new self($values, $manifests, $theme);
    }

    public static function read(string $file): ?self
    {
        $kept = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (!\is_array($kept) || !\is_array($kept['values'] ?? null) || !\is_array($kept['manifests'] ?? null)) {
            return null;
        }

        return new self(array_filter($kept['values'], \is_string(...)), $kept['manifests'], \is_string($kept['theme'] ?? null) ? $kept['theme'] : null);
    }

    public function write(string $file): void
    {
        (new Filesystem())->dumpFile($file, json_encode(['theme' => $this->theme, 'values' => $this->values, 'manifests' => $this->manifests], \JSON_THROW_ON_ERROR));
    }

    /** @param (\Closure(string): ?string)|null $over */
    public function selection(?\Closure $over = null): Selection
    {
        return Selection::of(Registry::of($this->manifests), fn (string $name): string => (null === $over ? null : $over($name)) ?? $this->values[$name] ?? '');
    }
}

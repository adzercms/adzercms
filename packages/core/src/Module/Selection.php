<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Module;

final readonly class Selection
{
    /** @param list<Installed> $modules */
    private function __construct(public array $modules)
    {
    }

    /** @param \Closure(string): string $environment */
    public static function of(Registry $registry, \Closure $environment): self
    {
        $chosen = [];
        foreach ($registry->kinds() as $kind) {
            $keys = self::keys($environment($kind->environment()));

            if ($kind->single() && \count($keys) > 1) {
                throw new \LogicException(sprintf('%s selects one module, selected: %s', $kind->environment(), implode(', ', $keys)));
            }

            foreach ($keys as $key) {
                $module = $registry->find($key);
                if (null === $module || $module->kind !== $kind) {
                    $available = array_map(static fn (Installed $module): string => $module->key, $registry->ofKind($kind));

                    throw new \LogicException(sprintf('module "%s" in %s is not installed, available: %s', $key, $kind->environment(), [] === $available ? 'none' : implode(', ', $available)));
                }
                $chosen[$key] = $module;
            }
        }

        $ordered = [];
        $seen = [];
        foreach ($chosen as $module) {
            self::place($module, $chosen, $registry, $seen, $ordered);
        }

        return new self($ordered);
    }

    /**
     * @param \Closure(string): string $environment
     *
     * @return array<string, string>
     */
    public static function toggled(Registry $registry, \Closure $environment, Installed $module, bool $on): array
    {
        if ($on) {
            return self::completed($registry, $environment, $module);
        }

        $name = $module->kind->environment();
        $value = implode(',', self::turned(self::keys($environment($name)), $module, false));

        self::of($registry, static fn (string $variable): string => $name === $variable ? $value : $environment($variable));

        return [$name => $value];
    }

    /**
     * @param \Closure(string): string $environment
     *
     * @return array<string, string>
     */
    public static function completed(Registry $registry, \Closure $environment, ?Installed $installed = null): array
    {
        $keys = [];
        foreach ($registry->kinds() as $kind) {
            $keys[$kind->environment()] = self::keys($environment($kind->environment()));
        }

        $added = [];
        $own = $installed?->kind->environment();
        if (null !== $own && !\in_array($installed->key, $keys[$own], true)) {
            $keys[$own] = self::turned($keys[$own], $installed, true);
            $added[$own] = implode(',', $keys[$own]);
        }
        $queue = array_merge(...array_values($keys));
        while (null !== $key = array_shift($queue)) {
            $module = $registry->find($key);
            if (null === $module) {
                continue;
            }
            foreach ([...array_map($registry->package(...), $module->requires), ...array_map($registry->only(...), $registry->required($module))] as $required) {
                if (null === $required) {
                    continue;
                }
                $name = $required->kind->environment();
                if (\in_array($required->key, $keys[$name], true) || ($required->kind->single() && [] !== $keys[$name])) {
                    continue;
                }
                $keys[$name][] = $required->key;
                $queue[] = $required->key;
                $added[$name] = implode(',', $keys[$name]);
            }
        }

        self::of($registry, static fn (string $variable): string => $added[$variable] ?? $environment($variable));

        return $added;
    }

    /** @return array<string, string>|string */
    public static function supplemented(?string $installed = null): array|string
    {
        try {
            $registry = Registry::installed();

            return self::completed($registry, self::environment(...), null === $installed ? null : self::module($registry, $installed));
        } catch (\LogicException $refusal) {
            return $refusal->getMessage();
        }
    }

    /** @return array<string, string>|string */
    public static function switched(string $package, bool $on): array|string
    {
        try {
            $registry = Registry::installed();
            $module = self::module($registry, $package);

            return $on === \in_array($module->key, self::keys(self::environment($module->kind->environment())), true)
                ? []
                : self::toggled($registry, self::environment(...), $module, $on);
        } catch (\LogicException $refusal) {
            return $refusal->getMessage();
        }
    }

    /** @return list<string> */
    public static function packages(): array
    {
        return array_map(static fn (Installed $module): string => $module->package, self::of(Registry::installed(), self::environment(...))->modules);
    }

    public static function environment(string $name): string
    {
        return (string) ($_SERVER[$name] ?? $_ENV[$name] ?? '');
    }

    public function id(): string
    {
        return [] === $this->modules
            ? ''
            : substr(hash('xxh128', implode(',', array_map(static fn (Installed $module): string => $module->key, $this->modules))), 0, 16);
    }

    private static function module(Registry $registry, string $package): Installed
    {
        return $registry->package($package) ?? throw new \LogicException(sprintf('module package %s is not installed', $package));
    }

    /**
     * @param list<string> $keys
     *
     * @return list<string>
     */
    private static function turned(array $keys, Installed $module, bool $on): array
    {
        $kept = $module->kind->single() && $on ? [] : array_values(array_diff($keys, [$module->key]));

        return $on ? [...$kept, $module->key] : $kept;
    }

    /** @return list<string> */
    private static function keys(string $value): array
    {
        return array_values(array_unique(array_filter(
            array_map(trim(...), explode(',', $value)),
            static fn (string $key): bool => '' !== $key,
        )));
    }

    /**
     * @param array<string, Installed> $chosen
     * @param array<string, true>      $seen
     * @param list<Installed>          $ordered
     */
    private static function place(Installed $module, array $chosen, Registry $registry, array &$seen, array &$ordered): void
    {
        if (isset($seen[$module->key])) {
            return;
        }
        $seen[$module->key] = true;

        foreach ($module->requires as $package) {
            $required = $registry->package($package) ?? throw new \LogicException(sprintf('module package %s is not installed', $package));
            if (!isset($chosen[$required->key])) {
                throw new \LogicException(sprintf('module "%s" requires module "%s" selected in %s', $module->key, $required->key, $required->kind->environment()));
            }
            self::place($required, $chosen, $registry, $seen, $ordered);
        }

        foreach ($registry->required($module) as $kind) {
            $providers = array_filter($chosen, static fn (Installed $chosen): bool => $chosen->kind === $kind);
            if ([] === $providers) {
                throw new \LogicException(sprintf('module "%s" requires a module selected in %s', $module->key, $kind->environment()));
            }
            foreach ($providers as $provider) {
                self::place($provider, $chosen, $registry, $seen, $ordered);
            }
        }

        $ordered[] = $module;
    }
}

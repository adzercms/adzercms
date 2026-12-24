<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Module;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Build\Builds;
use AdzerCMS\Core\Entity\ModuleOperation;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class Execution
{
    public function __construct(
        private Operations $operations,
        private Tree $tree,
        private Staging $staging,
        private Sources $sources,
        private TranslatorInterface $translator,
        private EntityManagerInterface $em,
    ) {
    }

    public function apply(ModuleOperation $operation): Composition|string|null
    {
        $package = $operation->getPackage();
        $action = $operation->getAction();

        return $this->outcome($this->operations->refusal($package, $action) ?? match ($action) {
            ModuleAction::Enable, ModuleAction::Disable => $this->toggle($operation),
            ModuleAction::Install => $this->install($package),
            ModuleAction::Update => $this->compose(self::updated($package)),
            ModuleAction::Remove => \is_string($selection = Selection::switched($package, false)) ? $selection : $this->compose(['remove', $package], $this->staging->orphaned($package, Selection::packages())),
            ModuleAction::Preview => $this->preview($package),
        });
    }

    public function resume(ModuleOperation $operation, string $committed, int $code): ?string
    {
        $package = $operation->getPackage();
        $selection = match ($operation->getAction()) {
            ModuleAction::Install => fn (string $stage): array|string => $this->tree->selection($stage, $package),
            ModuleAction::Update => fn (string $stage): array|string => $this->tree->selection($stage),
            ModuleAction::Remove => static fn (): array|string => Selection::switched($package, false),
            default => static fn (): array => [],
        };

        return $this->outcome($this->staging->resume(self::subject($operation), $committed, $code, $this->environment($operation), $selection));
    }

    /** @return array<string, string> */
    private function environment(ModuleOperation $operation): array
    {
        $build = Builds::fresh();
        $operation->build($build);
        $this->em->flush();

        return [...$this->sources->environment(), Builds::ENV => $build];
    }

    /**
     * @template T of Composition|string|null
     *
     * @param Refusal|T $outcome
     *
     * @return T|string
     */
    private function outcome(Composition|Refusal|string|null $outcome): Composition|string|null
    {
        return $outcome instanceof Refusal ? $outcome->reason->trans($this->translator) : $outcome;
    }

    private static function subject(ModuleOperation $operation): string
    {
        return \sprintf('%s module %s', ucfirst($operation->getAction()->value), $operation->getPackage());
    }

    private function toggle(ModuleOperation $operation): Refusal|string|null
    {
        $selection = Selection::switched($operation->getPackage(), ModuleAction::Enable === $operation->getAction());

        return \is_string($selection) ? $selection : $this->staging->run(self::subject($operation), $this->environment($operation), static fn (): array => $selection);
    }

    private function preview(string $package): ?string
    {
        $selection = Selection::switched($package, true);

        return \is_string($selection) ? $selection : $this->tree->preview($selection);
    }

    private function install(string $package): Composition|Refusal|string
    {
        $providers = $this->operations->providers($package);
        if ($providers instanceof Refusal) {
            return $providers;
        }
        $packages = [$package, ...array_column($providers, 'name')];

        return $this->compose(self::updated(...$packages), $packages);
    }

    /** @return list<string> */
    private static function updated(string ...$packages): array
    {
        return ['update', ...array_values($packages), Registry::ENGINE.'*', '--with-dependencies'];
    }

    /**
     * @param list<string> $command
     * @param list<string> $required
     */
    private function compose(array $command, array $required = []): Composition|string
    {
        return $this->staging->compose($command, $this->sources->environment(), $required);
    }
}

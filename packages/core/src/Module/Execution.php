<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Module;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Entity\ModuleOperation;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class Execution
{
    public function __construct(
        private Operations $operations,
        private Tree $tree,
        private Staging $staging,
        private Sources $sources,
        private TranslatorInterface $translator,
    ) {
    }

    public function apply(ModuleOperation $operation): Composition|string|null
    {
        $package = $operation->getPackage();
        $action = $operation->getAction();

        return $this->outcome($this->operations->refusal($package, $action) ?? match ($action) {
            ModuleAction::Enable, ModuleAction::Disable => $this->toggle($operation),
            ModuleAction::Install => $this->compose(['require', $package]),
            ModuleAction::Update => $this->compose(['update', Registry::engine($package) ? Registry::ENGINE.'*' : $package, '--with-dependencies']),
            ModuleAction::Remove => \is_string($selection = Selection::switched($package, false)) ? $selection : $this->compose(['remove', $package]),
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

        return $this->outcome($this->staging->resume(self::subject($operation), $committed, $code, $this->sources->environment(), $selection));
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

        return \is_string($selection) ? $selection : $this->staging->run(self::subject($operation), $this->sources->environment(), static fn (): array => $selection);
    }

    private function preview(string $package): ?string
    {
        $selection = Selection::switched($package, true);

        return \is_string($selection) ? $selection : $this->tree->preview($selection);
    }

    /** @param list<string> $command */
    private function compose(array $command): Composition|string
    {
        return $this->staging->compose($command, $this->sources->environment());
    }
}

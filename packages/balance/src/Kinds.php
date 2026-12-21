<?php

declare(strict_types=1);

namespace AdzerCMS\Balance;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Contracts\Translation\TranslatableInterface;

final class Kinds
{
    /** @var array<string, LedgerKind>|null */
    private ?array $declared = null;

    /** @param iterable<LedgerKinds> $owners */
    public function __construct(
        #[AutowireIterator(LedgerKinds::class)]
        private readonly iterable $owners,
    ) {
    }

    /** @return array<string, LedgerKind> */
    public function all(): array
    {
        if (null !== $this->declared) {
            return $this->declared;
        }

        $declared = [];
        foreach ($this->owners as $owner) {
            foreach ($owner->kinds() as $kind) {
                if (isset($declared[$kind->key()])) {
                    throw new \LogicException(\sprintf('movement kind %s is declared twice', $kind->key()));
                }
                $declared[$kind->key()] = $kind;
            }
        }

        return $this->declared = $declared;
    }

    public function of(string $key): LedgerKind
    {
        return $this->all()[$key] ?? new DroppedKind($key);
    }

    /** @return list<string> */
    public function uncounted(): array
    {
        return array_keys(array_filter($this->all(), static fn (LedgerKind $kind): bool => !$kind->counted()));
    }

    /** @return array<string, TranslatableInterface> */
    public function labels(): array
    {
        return array_map(static fn (LedgerKind $kind): TranslatableInterface => $kind->label(), $this->all());
    }
}

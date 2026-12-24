<?php

declare(strict_types=1);

namespace AdzerCMS\Referrals;

use AdzerCMS\Core\Account\Registration;
use AdzerCMS\Core\Entity\User;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Contracts\Translation\TranslatableInterface;

final readonly class Program
{
    /** @param iterable<Reward> $rewards */
    public function __construct(
        private Registration $registration,
        #[AutowireIterator(Reward::class)]
        private iterable $rewards,
    ) {
    }

    public function open(): bool
    {
        return $this->registration->offered() && [] !== $this->rewards();
    }

    /**
     * @param list<User> $invited
     *
     * @return array{terms: list<TranslatableInterface>, earned: list<TranslatableInterface>, brought: list<array<int, TranslatableInterface>>}
     */
    public function of(User $inviter, array $invited): array
    {
        $rewards = $this->rewards();

        return [
            'terms' => array_values(array_filter(array_map(static fn (Reward $reward): ?TranslatableInterface => $reward->terms(), $rewards))),
            'earned' => array_map(static fn (Reward $reward): TranslatableInterface => $reward->earned($inviter), $rewards),
            'brought' => [] === $invited ? [] : array_map(static fn (Reward $reward): array => $reward->brought($inviter, $invited), $rewards),
        ];
    }

    /** @return list<Reward> */
    private function rewards(): array
    {
        return array_values(array_filter([...$this->rewards], static fn (Reward $reward): bool => null !== $reward->terms()));
    }
}

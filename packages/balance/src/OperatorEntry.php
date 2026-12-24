<?php

declare(strict_types=1);

namespace AdzerCMS\Balance;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Entity\User;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\Translation\TranslatableInterface;

#[AutoconfigureTag]
interface OperatorEntry
{
    /** @return non-empty-list<LedgerKind> */
    public function kinds(): array;

    /** @return array{template: string, context: array<string, mixed>} */
    public function fields(User $user): array;

    public function enter(User $user, LedgerKind $kind, string $amount, Request $request): TranslatableInterface|Refusal;
}

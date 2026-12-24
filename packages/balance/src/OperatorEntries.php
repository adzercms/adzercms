<?php

declare(strict_types=1);

namespace AdzerCMS\Balance;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Ui\Money;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

final readonly class OperatorEntries
{
    /** @param iterable<OperatorEntry> $owners */
    public function __construct(
        #[AutowireIterator(OperatorEntry::class)]
        private iterable $owners,
    ) {
    }

    /** @return list<array{kinds: non-empty-list<LedgerKind>, template: string, context: array<string, mixed>}> */
    public function forms(User $user): array
    {
        $forms = [];
        foreach ($this->owners as $owner) {
            $forms[] = ['kinds' => $owner->kinds()] + $owner->fields($user);
        }

        return $forms;
    }

    public function enter(User $user, Request $request): TranslatableInterface|Refusal
    {
        $amount = Money::parse($request->request->getString('amount'));
        if (null === $amount || Money::isZero($amount)) {
            return new Refusal(t('balance.refusal.amount'));
        }

        $asked = $request->request->getString('kind');
        foreach ($this->owners as $owner) {
            foreach ($owner->kinds() as $kind) {
                if ($asked === $kind->key()) {
                    return $owner->enter($user, $kind, $amount, $request);
                }
            }
        }

        return new Refusal(t('balance.refusal.kind'));
    }
}

<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Ui\Fixture;

use AdzerCMS\Contracts\Ui\Cell;
use AdzerCMS\Contracts\Ui\Column;
use AdzerCMS\Contracts\Ui\Columns;
use AdzerCMS\Core\Entity\User;
use Symfony\Component\Translation\TranslatableMessage;

final class Ledger implements Columns
{
    public const BALANCE = 'ledger';
    public const LABEL = 'Ledger balance';

    /** @var array<int, string> */
    public array $balances = [];

    /** @var list<list<int>> */
    public array $asked = [];

    /** @var list<int>|null */
    public ?array $order = null;

    public function listing(): string
    {
        return self::ADMIN_USERS;
    }

    public function columns(): array
    {
        return [new Column(
            self::BALANCE,
            new TranslatableMessage(self::LABEL),
            order: fn (string $subject): string|array => $this->order ?? \sprintf('SELECT ledger.comment FROM %s ledger WHERE ledger.id = %s', User::class, $subject),
        )];
    }

    public function cells(array $subjects): array
    {
        $this->asked[] = $subjects;
        $cells = [];
        foreach (array_intersect_key($this->balances, array_flip($subjects)) as $user => $balance) {
            $cells[$user] = [self::BALANCE => new Cell($balance, str_starts_with($balance, '-') ? -1 : 0)];
        }

        return $cells;
    }

    public function search(string $term): array
    {
        return array_keys(array_filter($this->balances, static fn (string $balance): bool => $balance === $term));
    }
}

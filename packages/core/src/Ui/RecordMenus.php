<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Ui;

use AdzerCMS\Contracts\Ui\RecordGroup;
use AdzerCMS\Contracts\Ui\RecordItem;
use AdzerCMS\Contracts\Ui\RecordMenu;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatableInterface;
use Twig\Attribute\AsTwigFunction;

// ACMS-UI-0259
final readonly class RecordMenus
{
    /** @param iterable<RecordMenu> $owners */
    public function __construct(
        #[AutowireIterator(RecordMenu::class)]
        private iterable $owners,
        private UrlGeneratorInterface $urls,
    ) {
    }

    /** @return list<array{label: TranslatableInterface, href: string}> */
    #[AsTwigFunction('record_items')]
    public function of(string $record, int $id, string $group): array
    {
        $items = [];
        foreach ($this->owners as $owner) {
            if ($record === $owner->record()) {
                $items = [...$items, ...array_filter($owner->items(), static fn (RecordItem $item): bool => RecordGroup::from($group) === $item->group)];
            }
        }
        usort($items, static fn (RecordItem $left, RecordItem $right): int => $left->weight <=> $right->weight);

        return array_map(fn (RecordItem $item): array => [
            'label' => $item->label,
            'href' => $this->urls->generate($item->route, ['id' => $id] + $item->parameters),
        ], $items);
    }
}

<?php

declare(strict_types=1);

namespace AdzerCMS\Opotopo;

use AdzerCMS\Support\DigestLine;
use AdzerCMS\Support\DigestSection;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

use function Symfony\Component\Translation\t;

final readonly class ItemDigest implements DigestSection
{
    public function __construct(
        private ItemRegistry $items,
        private RefusedItems $refused,
        private TranslatorInterface $translator,
        private SettingsPage $page,
    ) {
    }

    public function lines(): array
    {
        $page = $this->page->url(RefusedItems::TABLE);

        return array_map(fn (array $row): DigestLine => new DigestLine($this->translator->trans('opotopo.digest.line', [
            'name' => $row['page']->name,
            'sku' => $row['item']->getSku(),
            'reason' => $row['item']->refusal(),
        ]), $page), $this->refused->shown($this->items->failed()));
    }

    public function summary(int $count): TranslatableInterface
    {
        return t('opotopo.digest.summary', ['count' => $count]);
    }
}

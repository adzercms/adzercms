<?php

declare(strict_types=1);

namespace AdzerCMS\Opotopo;

use AdzerCMS\Contracts\Ui\Fragment;
use AdzerCMS\Core\Ui\Column;
use AdzerCMS\Opotopo\Entity\GitSource;

use function Symfony\Component\Translation\t;

final readonly class PackageSources implements Fragment
{
    public const TABLE = 'sources';

    public function __construct(private SettingsPage $page, private ItemRegistry $items)
    {
    }

    public function place(): string
    {
        return SettingsPage::place();
    }

    public function fragment(?int $subject): ?array
    {
        $sources = $this->items->sourced();
        if ([] === $sources) {
            return null;
        }

        $table = $this->page->table(self::TABLE, [
            Column::live('position', t('opotopo.position'), static fn (GitSource $source): string => $source->getItem()->getCatalog().' '.$source->getItem()->getSku()),
            Column::live('repository', t('opotopo.sources.repository'), static fn (GitSource $source): string => $source->getRepositoryUrl()),
            Column::live('key', t('opotopo.sources.key'), static fn (GitSource $source): string => $source->getDeployKey())->aside(),
            Column::live('webhook', t('opotopo.sources.webhook'), static fn (GitSource $source): string => $source->getWebhookUrl())->aside(),
        ], 'position', live: true);

        return ['template' => '@Opotopo/_sources.html.twig', 'context' => ['table' => $table, 'rows' => $table->rows($sources)]];
    }
}

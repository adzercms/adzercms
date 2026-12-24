<?php

declare(strict_types=1);

namespace AdzerCMS\Opotopo;

use Nyholm\Psr7\Factory\Psr17Factory;
use Opotopo\SellerApi\Files\FileUploader;
use Opotopo\SellerApi\SellerApiClient;
use Opotopo\SellerApi\Sync\Synchronizer;
use Opotopo\SellerApi\Sync\SyncReport;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

final readonly class Export
{
    private const BATCH = 100;

    /**
     * @param iterable<Catalog> $catalogs
     * @param iterable<Synced>  $followers
     */
    public function __construct(
        private ItemRegistry $items,
        private FileRegistry $files,
        #[AutowireIterator(Catalog::class)]
        private iterable $catalogs,
        #[AutowireIterator(Synced::class)]
        private iterable $followers,
    ) {
    }

    public function run(SellerApiClient $client, ?string $catalog, bool $full): SyncReport
    {
        $catalogs = $this->named();
        // ACMS-OTO-0011
        if (null === $catalog) {
            $catalogs = array_fill_keys(array_diff($this->items->catalogs(), array_keys($catalogs)), new WithdrawnCatalog()) + $catalogs;
        }

        $report = (new Synchronizer($client, new FileUploader($client, $this->files, new Psr17Factory()), $this->items, self::BATCH))
            ->run($catalogs, $catalog, $full);
        $this->items->sources($report->gitSources);
        foreach ($this->followers as $follower) {
            $follower->synced($client);
        }

        return $report;
    }

    /** @return array<string, Catalog> */
    public function named(): array
    {
        $named = [];
        foreach ($this->catalogs as $catalog) {
            $named[$catalog->name()] = $catalog;
        }

        return $named;
    }
}

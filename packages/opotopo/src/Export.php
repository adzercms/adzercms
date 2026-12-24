<?php

declare(strict_types=1);

namespace AdzerCMS\Opotopo;

use Nyholm\Psr7\Factory\Psr17Factory;
use Opotopo\SellerApi\Catalog\KeyedCatalogSource;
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
        private Changes $changes,
    ) {
    }

    public function run(SellerApiClient $client, ?string $catalog, bool $full): SyncReport
    {
        $catalogs = $this->named();
        // ACMS-OTO-0011
        if (null === $catalog) {
            $catalogs = array_fill_keys(array_diff($this->items->catalogs(), array_keys($catalogs)), new WithdrawnCatalog()) + $catalogs;
        }

        $report = $this->synchronizer($client)->run($catalogs, $catalog, $full);
        $this->items->sources($report->gitSources);
        foreach ($this->followers as $follower) {
            $follower->synced($client);
        }

        return $report;
    }

    /** @return iterable<SyncReport> */
    public function changed(SellerApiClient $client): iterable
    {
        $synchronizer = $this->synchronizer($client);
        $catalogs = $this->named();
        while ([] !== $changes = $this->changes->first()) {
            $keys = [];
            foreach ($changes as $change) {
                $keys[$change['catalog']][] = $change['itemKey'];
            }
            foreach ($keys as $name => $own) {
                $catalog = $catalogs[$name] ?? null;
                if ($catalog instanceof KeyedCatalogSource) {
                    $report = $synchronizer->runKeys((string) $name, $catalog, $own);
                    $this->items->sources($report->gitSources);
                    yield $report;
                }
            }
            $this->changes->settle(array_column($changes, 'id'));
        }
    }

    private function synchronizer(SellerApiClient $client): Synchronizer
    {
        return new Synchronizer($client, new FileUploader($client, $this->files, new Psr17Factory()), $this->items, self::BATCH);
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

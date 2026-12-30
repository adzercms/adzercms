<?php

declare(strict_types=1);

namespace AdzerCMS\Opotopo;

use AdzerCMS\Core\Ui\Table;
use AdzerCMS\Opotopo\Entity\Item;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Opotopo\SellerApi\Sync\ItemState;
use Opotopo\SellerApi\Sync\ItemStore;
use Symfony\Contracts\Service\ResetInterface;

final class ItemRegistry implements ItemStore, ResetInterface
{
    /** @var array<string, array<string, true>> */
    private array $known = [];

    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /** @return list<string> */
    public function catalogs(): array
    {
        return array_values(array_filter($this->em->createQuery(\sprintf('SELECT DISTINCT i.catalog FROM %s i', Item::class))->getSingleColumnResult(), is_string(...)));
    }

    public function resend(): void
    {
        $this->em->createQuery(\sprintf('UPDATE %s i SET i.fingerprint = NULL', Item::class))->execute();
    }

    /** @return array<string, ItemState> */
    public function load(string $catalog): array
    {
        /** @var list<array{itemKey: string, sku: string, advertisementId: ?string, fingerprint: ?string, error: ?string, errorDetails: ?array<string, mixed>, errorText: ?string, remarks: ?array<string, mixed>, gitSource: ?array<string, mixed>, syncedAt: ?\DateTimeImmutable}> $rows */
        $rows = $this->em->createQuery(\sprintf('SELECT i.itemKey, i.sku, i.advertisementId, i.fingerprint, i.error, i.errorDetails, i.errorText, i.remarks, i.gitSource, i.syncedAt FROM %s i WHERE i.catalog = :catalog', Item::class))
            ->setParameter('catalog', $catalog)
            ->getArrayResult();

        $states = [];
        $this->known[$catalog] = [];
        foreach ($rows as $row) {
            $remarks = array_filter([Item::GIT_SOURCE => $row['gitSource']]) + ($row['remarks'] ?? []);
            $states[$row['itemKey']] = new ItemState($row['itemKey'], $row['sku'], $row['advertisementId'], $row['fingerprint'], $row['error'], $row['errorDetails'], $row['syncedAt'], $row['errorText'], $remarks ?: null);
            $this->known[$catalog][$row['itemKey']] = true;
        }

        return $states;
    }

    public function save(string $catalog, ItemState $state): void
    {
        if (!isset($this->known[$catalog][$state->key])) {
            $this->known[$catalog][$state->key] = true;
            $item = new Item($catalog, $state);
            $this->em->persist($item);
            $this->em->flush();
            $this->em->detach($item);

            return;
        }

        ['remarks' => $remarks, 'gitSource' => $source] = Item::remarked($state);
        $this->em->createQuery(\sprintf('UPDATE %s i SET i.sku = :sku, i.advertisementId = :advertisement, i.fingerprint = :fingerprint, i.error = :error, i.errorDetails = :details, i.errorText = :text, i.remarks = :remarks, i.gitSource = :source, i.syncedAt = :synced WHERE i.catalog = :catalog AND i.itemKey = :key', Item::class))
            ->setParameter('sku', $state->sku)
            ->setParameter('advertisement', $state->advertisementId)
            ->setParameter('fingerprint', $state->fingerprint)
            ->setParameter('error', $state->error)
            ->setParameter('details', $state->errorDetails, Types::JSON)
            ->setParameter('text', $state->errorText)
            ->setParameter('remarks', $remarks, Types::JSON)
            ->setParameter('source', $source, Types::JSON)
            ->setParameter('synced', $state->syncedAt, Types::DATETIME_IMMUTABLE)
            ->setParameter('catalog', $catalog)
            ->setParameter('key', $state->key)
            ->execute();
    }

    /** @param list<string> $keys */
    public function delete(string $catalog, array $keys): void
    {
        $this->em->createQuery(\sprintf('DELETE FROM %s i WHERE i.catalog = :catalog AND i.itemKey IN (:keys)', Item::class))
            ->setParameter('catalog', $catalog)
            ->setParameter('keys', $keys, ArrayParameterType::STRING)
            ->execute();

        foreach ($keys as $key) {
            unset($this->known[$catalog][$key]);
        }
    }

    /** @return array<string, string> */
    public function advertisements(string $catalog): array
    {
        /** @var list<array{itemKey: string, advertisementId: string}> $rows */
        $rows = $this->em->createQuery(\sprintf('SELECT i.itemKey, i.advertisementId FROM %s i WHERE i.catalog = :catalog AND i.advertisementId IS NOT NULL', Item::class))
            ->setParameter('catalog', $catalog)
            ->getArrayResult();

        return array_column($rows, 'advertisementId', 'itemKey');
    }

    /** @return list<Item> */
    public function failed(): array
    {
        return $this->em->createQuery(\sprintf('SELECT i FROM %s i WHERE i.error IS NOT NULL ORDER BY i.catalog, i.sku', Item::class))->getResult();
    }

    /** @return list<Item> */
    public function refused(Table $table): array
    {
        return $this->listed($table, 'i.error IS NOT NULL');
    }

    /** @return list<Item> */
    public function remarked(Table $table): array
    {
        return $this->listed($table, 'i.error IS NULL AND i.remarks IS NOT NULL');
    }

    /** @return list<GitSource> */
    public function sourced(): array
    {
        return array_map(
            static fn (Item $item): GitSource => $item->getGitSource(),
            $this->em->createQuery(\sprintf('SELECT i FROM %s i WHERE i.gitSource IS NOT NULL ORDER BY i.catalog, i.sku', Item::class))->getResult(),
        );
    }

    public function reset(): void
    {
        $this->known = [];
    }

    /** @return list<Item> */
    private function listed(Table $table, string $condition): array
    {
        $builder = $this->em->createQueryBuilder()->select('i')->from(Item::class, 'i')->where($condition);
        $table->search($builder, 'i.sku', 'i.catalog')->apply($builder);

        return $table->paginate($builder->getQuery());
    }
}

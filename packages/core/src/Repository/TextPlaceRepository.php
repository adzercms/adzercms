<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Repository;

use AdzerCMS\Core\Entity\TextPlace;
use AdzerCMS\Core\Text\PlaceKind;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<TextPlace> */
final class TextPlaceRepository extends ServiceEntityRepository
{
    public const PLACES = 3;
    public const FRESH = '-1 day';

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TextPlace::class);
    }

    /**
     * @param array<string, list<string>>|null $keys messages by their domain, null for every text
     *
     * @return array<string, array<string, list<array{kind: PlaceKind, place: string, page: ?string, url: ?string, site: bool}>>>
     */
    public function shown(?array $keys = null): array
    {
        if ([] === $keys) {
            return [];
        }

        $held = $this->createQueryBuilder('p')->select('p.domain', 'p.message', 'p.kind', 'p.place', 'p.page', 'p.url', 'p.site');
        $at = 0;
        foreach ($keys ?? [] as $domain => $messages) {
            ++$at;
            $held->orWhere("p.domain = :domain$at AND p.message IN (:messages$at)")
                ->setParameter("domain$at", $domain)->setParameter("messages$at", $messages, ArrayParameterType::STRING);
        }

        $shown = [];
        foreach ($held->getQuery()->getArrayResult() as $row) {
            $shown[$row['domain']][$row['message']][] = ['kind' => $row['kind'], 'place' => $row['place'], 'page' => $row['page'], 'url' => $row['url'], 'site' => $row['site']];
        }

        return $shown;
    }

    /** @param list<array{string, string}> $keys */
    public function confirm(PlaceKind $kind, string $place, ?string $page, ?string $url, bool $site, array $keys, \DateTimeImmutable $now): void
    {
        $fresh = $now->modify(self::FRESH);
        $added = $stale = $gone = [];
        foreach ($keys as [$domain, $message]) {
            $added[$domain][$message] = true;
        }

        $own = $this->createQueryBuilder('p')->select('p.domain', 'p.message', 'p.url', 'p.seenAt')
            ->where('p.kind = :kind')->andWhere('p.place = :place')
            ->setParameter('kind', $kind)->setParameter('place', $place)
            ->getQuery()->getArrayResult();
        foreach ($own as $row) {
            if (isset($added[$row['domain']][$row['message']])) {
                unset($added[$row['domain']][$row['message']]);
                if ($row['seenAt'] < $fresh) {
                    $stale[$row['domain']][] = $row['message'];
                }
            } elseif ($row['url'] === $url) {
                $gone[$row['domain']][] = $row['message'];
            }
        }

        foreach ($stale as $domain => $messages) {
            $this->at($kind, $place, $domain, $messages)->update()
                ->set('p.page', ':page')->set('p.url', ':url')->set('p.site', ':site')->set('p.seenAt', ':now')
                ->setParameter('page', $page)->setParameter('url', $url)->setParameter('site', $site)->setParameter('now', $now, Types::DATETIME_IMMUTABLE)
                ->getQuery()->execute();
        }
        foreach ($gone as $domain => $messages) {
            $this->at($kind, $place, $domain, $messages)->delete()->getQuery()->execute();
        }

        $rows = [];
        foreach ($added as $domain => $messages) {
            foreach ($this->open($domain, array_keys($messages)) as $message) {
                $rows[] = ['domain' => $domain, 'message' => $message, 'kind' => $kind->value, 'place' => $place, 'page' => $page, 'url' => $url, 'site' => $site, 'seenAt' => $now];
            }
        }
        $this->insert($rows);
    }

    // ACMS-CORE-1385
    /** @param list<string> $routes */
    public function sweep(array $routes): int
    {
        $held = $this->createQueryBuilder('p')->select('DISTINCT p.place', 'p.page')
            ->where('p.page IS NOT NULL')
            ->getQuery()->getArrayResult();
        $gone = array_values(array_diff(array_unique([...array_column($held, 'place'), ...array_column($held, 'page')]), $routes));

        return [] === $gone ? 0 : (int) $this->createQueryBuilder('p')->delete()
            ->where('p.page IS NOT NULL')->andWhere('p.place IN (:gone) OR p.page IN (:gone)')
            ->setParameter('gone', $gone, ArrayParameterType::STRING)
            ->getQuery()->execute();
    }

    /** @param list<string> $messages */
    private function at(PlaceKind $kind, string $place, string $domain, array $messages): QueryBuilder
    {
        return $this->createQueryBuilder('p')
            ->where('p.kind = :kind')->andWhere('p.place = :place')->andWhere('p.domain = :domain')->andWhere('p.message IN (:messages)')
            ->setParameter('kind', $kind)->setParameter('place', $place)->setParameter('domain', $domain)
            ->setParameter('messages', $messages, ArrayParameterType::STRING);
    }

    /**
     * @param list<string> $messages
     *
     * @return list<string>
     */
    private function open(string $domain, array $messages): array
    {
        if ([] === $messages) {
            return [];
        }

        $held = [];
        foreach ($this->createQueryBuilder('p')->select('p.message', 'COUNT(p.place) AS places')
            ->where('p.domain = :domain')->andWhere('p.message IN (:messages)')->groupBy('p.message')
            ->setParameter('domain', $domain)->setParameter('messages', $messages, ArrayParameterType::STRING)
            ->getQuery()->getArrayResult() as $row) {
            $held[$row['message']] = (int) $row['places'];
        }

        return array_values(array_filter($messages, static fn (string $message): bool => ($held[$message] ?? 0) < self::PLACES));
    }

    /** @param list<array<string, mixed>> $rows */
    private function insert(array $rows): void
    {
        if ([] === $rows) {
            return;
        }

        $meta = $this->getClassMetadata();
        $types = [$meta->getColumnName('site') => Types::BOOLEAN, $meta->getColumnName('seenAt') => Types::DATETIME_IMMUTABLE];
        $connection = $this->getEntityManager()->getConnection();
        try {
            $connection->transactional(static function () use ($connection, $meta, $rows, $types): void {
                foreach ($rows as $row) {
                    $connection->insert($meta->getTableName(), array_combine(array_map($meta->getColumnName(...), array_keys($row)), $row), $types);
                }
            });
        } catch (UniqueConstraintViolationException) {
            return;
        }
    }
}

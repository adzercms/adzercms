<?php

declare(strict_types=1);

namespace AdzerCMS\Posts\Repository;

use AdzerCMS\Core\Ui\Filter;
use AdzerCMS\Core\Ui\Table;
use AdzerCMS\Posts\Entity\Publication;
use AdzerCMS\Posts\PublicationState;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Publication> */
class PublicationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Publication::class);
    }

    /** @return list<string> */
    public function channels(string $source, string $record): array
    {
        return array_map(static fn (Publication $publication): string => $publication->getChannel(), $this->findBy(['source' => $source, 'record' => $record]));
    }

    /**
     * @param list<string> $channels
     *
     * @return list<int>
     */
    public function due(array $channels, \DateTimeImmutable $moment): array
    {
        return array_values(array_map(intval(...), $this->createQueryBuilder('p')
            ->select('p.id')
            ->where('p.state = :state')
            ->andWhere('p.dueAt <= :moment')
            ->andWhere('p.channel IN (:channels)')
            ->setParameter('state', PublicationState::Waiting)
            ->setParameter('moment', $moment)
            ->setParameter('channels', $channels)
            ->orderBy('p.id', \SortDirection::Ascending)
            ->getQuery()
            ->getSingleColumnResult()));
    }

    public function claim(int $id): ?Publication
    {
        $claimed = $this->getEntityManager()->createQuery(\sprintf('UPDATE %s p SET p.state = :sending WHERE p.id = :id AND p.state = :waiting', Publication::class))
            ->execute(['sending' => PublicationState::Sending, 'id' => $id, 'waiting' => PublicationState::Waiting]);
        $publication = 0 === $claimed ? null : $this->find($id);
        if (null !== $publication) {
            $this->getEntityManager()->refresh($publication);
        }

        return $publication;
    }

    public function abandon(): void
    {
        $this->getEntityManager()->createQuery(\sprintf('UPDATE %s p SET p.state = :refused, p.reason = NULL WHERE p.state = :sending', Publication::class))
            ->execute(['refused' => PublicationState::Refused, 'sending' => PublicationState::Sending]);
    }

    /** @return list<Publication> */
    public function listing(Table $table): array
    {
        $builder = $this->createQueryBuilder('p');
        $term = $table->term();
        if ('' !== $term) {
            $builder->andWhere(Filter::matching($builder, $term, ['p.title']));
        }
        $table->search($builder, 'p.title')->apply($builder);

        return $table->paginate($builder->addOrderBy('p.id', \SortDirection::Descending)->getQuery());
    }
}

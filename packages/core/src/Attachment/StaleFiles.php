<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Attachment;

use AdzerCMS\Core\Photo\PhotoRecord;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\Events;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpKernel\KernelEvents;

#[AsDoctrineListener(event: Events::onFlush)]
#[AsDoctrineListener(event: Events::postFlush)]
#[AsEventListener(event: KernelEvents::TERMINATE, method: 'release')]
#[AsEventListener(event: ConsoleEvents::TERMINATE, method: 'release')]
final class StaleFiles
{
    private const string STORED = 'file.storedName';

    /** @var list<array{class-string, array<string, mixed>, string, string, non-empty-list<string>}> */
    private array $left = [];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly EventDispatcherInterface $events,
        #[Autowire('%adzercms.files_dir%')]
        private readonly string $directory,
    ) {
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        $unit = $args->getObjectManager()->getUnitOfWork();

        foreach ($unit->getScheduledEntityUpdates() as $entity) {
            $changes = $unit->getEntityChangeSet($entity);
            foreach (self::places($entity) as $field => $place) {
                $change = $changes[$field] ?? null;
                if (\is_array($change)) {
                    $this->leave($entity, $field, $place, array_diff(self::names($change[0]), self::names($change[1])));
                }
            }
        }

        foreach ($unit->getScheduledEntityDeletions() as $entity) {
            foreach (self::places($entity) as $field => $place) {
                $unit->initializeObject($entity);
                $this->leave($entity, $field, $place, self::names($unit->getOriginalEntityData($entity)[$field] ?? null));
            }
        }
    }

    public function postFlush(PostFlushEventArgs $args): void
    {
        if (!$args->getObjectManager()->getConnection()->isTransactionActive()) {
            $this->release();
        }
    }

    public function release(): void
    {
        $left = $this->left;
        $this->left = [];
        foreach ($left as [$class, $identifier, $field, $place, $names]) {
            foreach (array_diff($names, $this->held($class, $identifier, $field)) as $name) {
                (new Filesystem())->remove($this->directory.'/'.$place.'/'.$name);
                $this->events->dispatch(new FileGone($place, $name));
            }
        }
    }

    /** @param array<string> $names */
    private function leave(object $entity, string $field, string $place, array $names): void
    {
        if ([] !== $names) {
            $this->left[] = [$this->em->getClassMetadata($entity::class)->getName(), $this->em->getUnitOfWork()->getEntityIdentifier($entity), $field, $place, array_values($names)];
        }
    }

    /**
     * @param class-string         $class
     * @param array<string, mixed> $identifier
     *
     * @return list<string>
     */
    private function held(string $class, array $identifier, string $field): array
    {
        $builder = $this->em->createQueryBuilder()->select('r.'.$field.' AS held')->from($class, 'r');
        foreach ($identifier as $key => $value) {
            $builder->andWhere('r.'.$key.' = :'.$key)->setParameter($key, $value);
        }

        /** @var list<array{held: mixed}> $rows */
        $rows = $builder->getQuery()->getResult();

        return self::names($rows[0]['held'] ?? null);
    }

    /** @return array<string, string> */
    private static function places(object $entity): array
    {
        return ($entity instanceof AttachmentRecord ? [self::STORED => $entity::folder()] : [])
            + ($entity instanceof PhotoRecord ? $entity::photoPlaces() : []);
    }

    /** @return list<string> */
    private static function names(mixed $value): array
    {
        return array_values(array_filter((array) $value, \is_string(...)));
    }
}

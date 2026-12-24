<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Seo;

use AdzerCMS\Core\Entity\SourceChange;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;

use function Symfony\Component\Clock\now;

#[AsDoctrineListener(event: Events::onFlush)]
final readonly class SourceChanges
{
    public function __construct(private PageMap $pages)
    {
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        $em = $args->getObjectManager();
        $uow = $em->getUnitOfWork();
        $tracked = array_flip($this->pages->tracked($em));
        $changed = [];
        foreach ([...$uow->getScheduledEntityInsertions(), ...$uow->getScheduledEntityUpdates(), ...$uow->getScheduledEntityDeletions()] as $entity) {
            $source = $em->getClassMetadata($entity::class)->getTableName();
            if (isset($tracked[$source])) {
                $changed[$source] = true;
            }
        }
        if ([] === $changed) {
            return;
        }

        $metadata = $em->getClassMetadata(SourceChange::class);
        foreach (self::marked($em, array_keys($changed)) as $change) {
            if ($uow->isScheduledForInsert($change)) {
                $uow->computeChangeSet($metadata, $change);
            } else {
                $uow->recomputeSingleEntityChangeSet($metadata, $change);
            }
        }
    }

    /** @param class-string $entity */
    public static function touch(EntityManagerInterface $em, string $entity): void
    {
        self::marked($em, [$em->getClassMetadata($entity)->getTableName()]);
        $em->flush();
    }

    /**
     * @param list<string> $sources
     *
     * @return array<string, SourceChange>
     */
    private static function marked(EntityManagerInterface $em, array $sources): array
    {
        $marked = [];
        foreach ($em->getRepository(SourceChange::class)->findBy(['source' => $sources]) as $change) {
            $change->touch(now());
            $marked[$change->getSource()] = $change;
        }
        foreach (array_diff($sources, array_keys($marked)) as $source) {
            $em->persist($marked[$source] = new SourceChange($source, now()));
        }

        return $marked;
    }
}

<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Journal;

use AdzerCMS\Contracts\Journal\Recorded;
use AdzerCMS\Core\Account\LoginNames;
use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Entity\JournalEntry;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Setting\Settings;
use AdzerCMS\Core\Site\RecordLanguages;
use AdzerCMS\Core\Site\TranslatedRecord;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Event\PostPersistEventArgs;
use Doctrine\ORM\Events;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\Authentication\Token\SwitchUserToken;

#[AsDoctrineListener(event: Events::onFlush)]
#[AsDoctrineListener(event: Events::postPersist)]
final class Journal
{
    /** @var array<class-string, ?Subject> */
    private array $subjects = [];

    /** @var \WeakMap<object, JournalEntry> */
    private readonly \WeakMap $unnumbered;

    public function __construct(private readonly Security $security, private readonly LoginNames $names)
    {
        $this->unnumbered = new \WeakMap();
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        $em = $args->getObjectManager();
        $unit = $em->getUnitOfWork();
        $changes = [];

        foreach ([[$unit->getScheduledEntityInsertions(), true], [$unit->getScheduledEntityUpdates(), null], [$unit->getScheduledEntityDeletions(), false]] as [$entities, $created]) {
            foreach ($entities as $entity) {
                $subject = $this->subject($em, $entity);
                $edits = match (true) {
                    null === $subject => [],
                    null === $created => $this->edits($em, $subject, $entity, $unit->getEntityChangeSet($entity)),
                    default => $this->existence($em, $subject, $entity, $created),
                };
                if (null !== $subject && [] !== $edits) {
                    $changes[] = [$entity, $subject, $edits];
                }
            }
        }
        if ([] === $changes) {
            return;
        }

        $user = $this->actor($em);
        $admin = Role::Admin === $user?->getRole();
        $actor = null === $user ? null : $this->names->of($user);
        $metadata = $em->getClassMetadata(JournalEntry::class);
        foreach ($changes as [$entity, $subject, $edits]) {
            if (!$admin && !$subject->declared->everyone) {
                continue;
            }
            $record = $this->name($em, $entity);
            $id = self::number($em, $entity);
            foreach ($edits as [$field, $was, $became, $concealed]) {
                $entry = new JournalEntry($user, $actor, $subject->declared->kind, $record, $id, $field, $was, $became, $concealed);
                $em->persist($entry);
                $unit->computeChangeSet($metadata, $entry);
                if (null === $id && $unit->isScheduledForInsert($entity)) {
                    $this->unnumbered[$entity] = $entry;
                }
            }
        }
    }

    public function postPersist(PostPersistEventArgs $args): void
    {
        $entity = $args->getObject();
        $entry = $this->unnumbered[$entity] ?? null;
        if (null === $entry) {
            return;
        }

        unset($this->unnumbered[$entity]);
        $em = $args->getObjectManager();
        $record = $entry->getRecord();
        $changes = array_filter([
            'record' => [$record, '' === $record ? $this->name($em, $entity) : $record],
            'recordId' => [null, self::number($em, $entity)],
        ], static fn (array $change): bool => $change[0] !== $change[1]);
        if ([] !== $changes) {
            $em->getUnitOfWork()->scheduleExtraUpdate($entry, $changes);
        }
    }

    /** @return list<array{?string, ?string, ?string, bool}> */
    private function existence(EntityManagerInterface $em, Subject $subject, object $entity, bool $created): array
    {
        $field = $subject->declared->value;
        $value = null === $field ? null : $em->getClassMetadata($entity::class)->getFieldValue($entity, $field);
        $concealed = null !== $field && self::secret($subject, $field, $value);
        $shown = null === $field || $concealed ? JournalEntry::PRESENT : $this->text($em, $value);

        return [[$field, $created ? null : $shown, $created ? $shown : null, $concealed]];
    }

    /**
     * @param array<string, mixed> $changes
     *
     * @return list<array{?string, ?string, ?string, bool}>
     */
    private function edits(EntityManagerInterface $em, Subject $subject, object $entity, array $changes): array
    {
        $edits = [];
        $changes = array_diff_key($changes, $em->getClassMetadata($entity::class)->embeddedClasses);
        foreach ($entity instanceof TranslatedRecord ? RecordLanguages::changed($entity, $changes) : $changes as $field => $change) {
            if (!\is_array($change) || $subject->observes($field)) {
                continue;
            }
            [$former, $current] = $change;
            $former = $current instanceof Act ? null : $former;
            $concealed = self::secret($subject, $field, $former) || self::secret($subject, $field, $current);
            [$was, $became] = $concealed
                ? array_map(static fn (mixed $value): ?string => null === $value ? null : JournalEntry::PRESENT, [$former, $current])
                : [$this->text($em, $former), $this->text($em, $current)];
            if ($concealed || $was !== $became) {
                $edits[] = [$field, $was, $became, $concealed];
            }
        }

        return $edits;
    }

    private function subject(EntityManagerInterface $em, object $entity): ?Subject
    {
        $metadata = $em->getClassMetadata($entity::class);
        $class = $metadata->getName();
        if (!\array_key_exists($class, $this->subjects)) {
            $this->subjects[$class] = Subject::of($metadata->getReflectionClass());
        }

        return $this->subjects[$class];
    }

    private function actor(EntityManagerInterface $em): ?User
    {
        $token = $this->security->getToken();
        $user = ($token instanceof SwitchUserToken ? $token->getOriginalToken() : $token)?->getUser();

        return $user instanceof User ? $em->find(User::class, $user->getId()) : null;
    }

    private function name(EntityManagerInterface $em, object $entity): string
    {
        return match (true) {
            $entity instanceof Recorded => $entity->journalName(),
            $entity instanceof User => null === $entity->getId()
                ? LoginNames::contact($entity->getEmail() ?? $entity->getPhone()) ?? $entity->getComment() ?? implode(' ', array_filter([$entity->getLastName(), $entity->getFirstName(), $entity->getMiddleName()]))
                : $this->names->of($entity),
            default => implode(', ', array_map(static fn (mixed $part): string => \is_scalar($part) ? (string) $part : '', $em->getClassMetadata($entity::class)->getIdentifierValues($entity))),
        };
    }

    // ACMS-CORE-1377
    private static function number(EntityManagerInterface $em, object $entity): ?int
    {
        $id = array_values($em->getClassMetadata($entity::class)->getIdentifierValues($entity));

        return 1 === \count($id) && \is_int($id[0]) ? $id[0] : null;
    }

    private static function secret(Subject $subject, string $field, mixed $value): bool
    {
        return $subject->conceals($field) || (\is_string($value) && str_starts_with($value, Settings::SECRET));
    }

    private function text(EntityManagerInterface $em, mixed $value): ?string
    {
        return match (true) {
            null === $value => null,
            $value instanceof \DateTimeInterface => $value->format(\DATE_ATOM),
            $value instanceof \BackedEnum => (string) $value->value,
            $value instanceof Act => (string) $value,
            \is_bool($value) => $value ? '1' : '0',
            \is_array($value) => array_is_list($value) && array_all($value, static fn (mixed $item): bool => \is_scalar($item)) ? implode(', ', $value) : json_encode($value, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES),
            \is_object($value) => $this->name($em, $value),
            default => (string) $value,
        };
    }
}

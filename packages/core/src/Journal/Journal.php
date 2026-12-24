<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Journal;

use AdzerCMS\Contracts\Journal\Recorded;
use AdzerCMS\Core\Account\LoginNames;
use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Entity\JournalEntry;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Setting\Settings;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\Authentication\Token\SwitchUserToken;

#[AsDoctrineListener(event: Events::onFlush)]
final class Journal
{
    /** @var array<class-string, ?Subject> */
    private array $subjects = [];

    public function __construct(private readonly Security $security, private readonly LoginNames $names)
    {
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        $em = $args->getObjectManager();
        $unit = $em->getUnitOfWork();
        $changes = [];

        foreach ($unit->getScheduledEntityInsertions() as $entity) {
            array_push($changes, ...$this->existence($em, $entity, true));
        }
        foreach ($unit->getScheduledEntityUpdates() as $entity) {
            array_push($changes, ...$this->edits($em, $entity, $unit->getEntityChangeSet($entity)));
        }
        foreach ($unit->getScheduledEntityDeletions() as $entity) {
            array_push($changes, ...$this->existence($em, $entity, false));
        }
        if ([] === $changes) {
            return;
        }

        $user = $this->actor($em);
        $admin = Role::Admin === $user?->getRole();
        $actor = null === $user ? null : $this->names->of($user);
        $metadata = $em->getClassMetadata(JournalEntry::class);
        foreach ($changes as [$subject, $record, $field, $was, $became, $concealed]) {
            if ($admin || $subject->declared->everyone) {
                $entry = new JournalEntry($user, $actor, $subject->declared->kind, $record, $field, $was, $became, $concealed);
                $em->persist($entry);
                $unit->computeChangeSet($metadata, $entry);
            }
        }
    }

    /** @return list<array{Subject, string, ?string, ?string, ?string, bool}> */
    private function existence(EntityManagerInterface $em, object $entity, bool $created): array
    {
        $subject = $this->subject($em, $entity);
        if (null === $subject) {
            return [];
        }

        $field = $subject->declared->value;
        $value = null === $field ? null : $em->getClassMetadata($entity::class)->getFieldValue($entity, $field);
        $concealed = null !== $field && self::secret($subject, $field, $value);
        $shown = null === $field || $concealed ? JournalEntry::PRESENT : $this->text($em, $value);

        return [[$subject, $this->name($em, $entity), $field, $created ? null : $shown, $created ? $shown : null, $concealed]];
    }

    /**
     * @param array<string, mixed> $changes
     *
     * @return list<array{Subject, string, ?string, ?string, ?string, bool}>
     */
    private function edits(EntityManagerInterface $em, object $entity, array $changes): array
    {
        $subject = $this->subject($em, $entity);
        if (null === $subject) {
            return [];
        }

        $edits = [];
        foreach ($changes as $field => $change) {
            if (!\is_array($change) || $subject->observes($field)) {
                continue;
            }
            [$former, $current] = $change;
            $concealed = self::secret($subject, $field, $former) || self::secret($subject, $field, $current);
            [$was, $became] = $concealed
                ? array_map(static fn (mixed $value): ?string => null === $value ? null : JournalEntry::PRESENT, [$former, $current])
                : [$this->text($em, $former), $this->text($em, $current)];
            if ($concealed || $was !== $became) {
                $edits[] = [$subject, $this->name($em, $entity), $field, $was, $became, $concealed];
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
            \is_bool($value) => $value ? '1' : '0',
            \is_array($value) => array_all($value, is_scalar(...)) && array_is_list($value) ? implode(', ', $value) : json_encode($value, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES),
            \is_object($value) => $this->name($em, $value),
            default => (string) $value,
        };
    }
}

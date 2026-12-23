<?php

declare(strict_types=1);

namespace AdzerCMS\Mailing;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Notice\Channel;
use AdzerCMS\Core\Notice\Channels;
use AdzerCMS\Core\Notice\Notifier;
use AdzerCMS\Core\Notice\QuietHours;
use AdzerCMS\Core\Notice\Status;
use AdzerCMS\Core\Repository\UserRepository;
use AdzerCMS\Core\Ui\Filter;
use AdzerCMS\Mailing\Entity\Broadcast;
use AdzerCMS\Mailing\Repository\BroadcastRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

use function Symfony\Component\Translation\t;

final readonly class Broadcasts
{
    public const EVERYONE = 'all';
    public const LIMIT = 536;

    private const BATCH = 50;

    /** @param iterable<Audience> $audiences */
    public function __construct(
        private BroadcastRepository $queue,
        private UserRepository $users,
        private Channels $channels,
        private Notifier $notifier,
        private QuietHours $quiet,
        private EntityManagerInterface $em,
        #[AutowireIterator(Audience::class)]
        private iterable $audiences,
    ) {
    }

    /** @return array<string, Audience> */
    public function audiences(): array
    {
        $audiences = [];
        foreach ($this->audiences as $audience) {
            $audiences[$audience->key()] = $audience;
        }

        return $audiences;
    }

    public function filter(string $scope): ?Filter
    {
        return ($this->audiences()[$scope] ?? null)?->filter();
    }

    private function offers(string $scope, string $value): bool
    {
        return self::EVERYONE === $scope || (isset($this->audiences()[$scope]) && ($this->filter($scope)?->accepts($value) ?? true));
    }

    /** @return list<User> */
    public function reachable(string $scope, string $value, ?Channel $channel): array
    {
        $users = $this->users->unarchived();
        $reaching = $this->channels->reachingEach($users, $channel);
        $users = array_values(array_filter($users, static fn (User $user, int $at): bool => [] !== $reaching[$at], \ARRAY_FILTER_USE_BOTH));

        return self::EVERYONE === $scope ? $users : (($this->audiences()[$scope] ?? null)?->select($users, $value) ?? []);
    }

    public function queue(string $body, string $scope, string $value, string $channel): int|Refusal
    {
        $body = trim($body);
        if ('' === $body) {
            return new Refusal(t('mailing.refusal.empty'));
        }
        if (mb_strlen($body) > self::LIMIT) {
            return new Refusal(t('mailing.refusal.long', ['limit' => self::LIMIT]));
        }

        if (!$this->offers($scope, $value)) {
            return new Refusal(t('mailing.refusal.scope'));
        }

        $only = $this->channels->ready($channel);
        if ('' !== $channel && null === $only) {
            return new Refusal(t('mailing.refusal.channel'));
        }

        $recipients = \count($this->reachable($scope, $value, $only));
        if (0 === $recipients) {
            return new Refusal(t('mailing.refusal.nobody'));
        }

        $this->em->persist(new Broadcast($body, $scope, $value, $channel));
        $this->em->flush();

        return $recipients;
    }

    public function drop(int $number): bool
    {
        $broadcast = $this->queue->find($number);
        if (null === $broadcast) {
            return false;
        }

        $this->em->remove($broadcast);
        $this->em->flush();

        return true;
    }

    /** @return \Generator<int, array{sent: int, failed: int}> */
    public function send(): \Generator
    {
        foreach ($this->queue->numbers() as $number) {
            $counts = $this->deliver($number);
            if (null !== $counts) {
                $this->drop($number);
                yield $number => $counts;
            }
        }
    }

    /** @return array{sent: int, failed: int}|null */
    private function deliver(int $number): ?array
    {
        $broadcast = $this->sendable($number);
        if (null === $broadcast) {
            return null;
        }

        $users = $this->reachable($broadcast->getScope(), $broadcast->getSelection(), $this->channels->ready($broadcast->getChannel()));
        $counts = ['sent' => 0, 'failed' => 0];
        foreach (array_chunk(array_map(static fn (User $user): ?int => $user->getId(), $users), self::BATCH) as $batch) {
            $this->em->clear();
            $broadcast = $this->sendable($number);
            if (null === $broadcast) {
                return null;
            }

            $notices = $this->notifier->each(
                $this->users->findBy(['id' => $batch], ['id' => 'ASC']),
                MailingEvent::Broadcast,
                ['body' => $broadcast->getBody()],
                'mailing.'.$number,
                $this->channels->ready($broadcast->getChannel()),
                $broadcast->getCreatedAt(),
            );
            foreach ($notices as $notice) {
                ++$counts[Status::Failed === $notice->getStatus() ? 'failed' : 'sent'];
            }
        }

        return $counts;
    }

    private function sendable(int $number): ?Broadcast
    {
        $broadcast = $this->quiet->holds() ? null : $this->queue->find($number);
        $channel = $broadcast?->getChannel() ?? '';

        return '' === $channel || null !== $this->channels->ready($channel) ? $broadcast : null;
    }
}

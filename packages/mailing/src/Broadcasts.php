<?php

declare(strict_types=1);

namespace AdzerCMS\Mailing;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Module\Snapshot;
use AdzerCMS\Core\Notice\Channel;
use AdzerCMS\Core\Notice\Channels;
use AdzerCMS\Core\Notice\Notifier;
use AdzerCMS\Core\Notice\Rounds;
use AdzerCMS\Core\Repository\UserRepository;
use AdzerCMS\Core\Ui\Filter;
use AdzerCMS\Mailing\Entity\Broadcast;
use AdzerCMS\Mailing\Repository\BroadcastRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\HttpFoundation\Request;

use function Symfony\Component\Translation\t;

final readonly class Broadcasts
{
    public const EVERYONE = 'all';
    public const LIMIT = 536;
    private const SNAPSHOT = 'mailing.recipients.';
    private const RECIPIENTS = 'recipients';

    /** @param iterable<Audience> $audiences */
    public function __construct(
        private BroadcastRepository $queue,
        private UserRepository $users,
        private Channels $channels,
        private Notifier $notifier,
        private Rounds $rounds,
        private EntityManagerInterface $em,
        private Snapshot $store,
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

    // ACMS-CORE-1398
    /** @return array{at: \DateTimeImmutable, recipients: int} */
    public function counted(string $scope, string $value, ?Channel $channel, Request $request): array
    {
        $key = self::SNAPSHOT.hash('xxh128', implode("\n", [$scope, $value, $channel?->key()]));
        $answer = $this->store->answer($key, $request, fn (): array => [self::RECIPIENTS => \count($this->reachable($scope, $value, $channel))]);
        $recipients = $answer['rows'][self::RECIPIENTS] ?? null;

        return \is_int($recipients) ? ['at' => $answer['at'], self::RECIPIENTS => $recipients] : throw new \LogicException('The snapshot of a scope holds no count');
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
        return $this->rounds->each(function () use ($number): ?array {
            $broadcast = $this->sendable($number);

            return null === $broadcast ? null : array_map(
                static fn (User $user): int => (int) $user->getId(),
                $this->reachable($broadcast->getScope(), $broadcast->getSelection(), $this->channels->ready($broadcast->getChannel())),
            );
        }, function (array $users) use ($number): ?array {
            $broadcast = $this->sendable($number);

            return null === $broadcast ? null : $this->notifier->each(
                $users,
                MailingEvent::Broadcast,
                ['body' => $broadcast->getBody()],
                'mailing.'.$number,
                $this->channels->ready($broadcast->getChannel()),
                $broadcast->getCreatedAt(),
            );
        });
    }

    private function sendable(int $number): ?Broadcast
    {
        $broadcast = $this->queue->find($number);
        $channel = $broadcast?->getChannel() ?? '';

        return '' === $channel || null !== $this->channels->ready($channel) ? $broadcast : null;
    }
}

<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Notice;

use AdzerCMS\Contracts\Notice\Event;
use AdzerCMS\Core\Account\AdvertisingConsent;
use AdzerCMS\Core\Account\ContactKind;
use AdzerCMS\Core\Entity\CabinetNotice;
use AdzerCMS\Core\Entity\Notice;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Repository\NoticeRepository;
use AdzerCMS\Core\Setting\Language;
use AdzerCMS\Core\Site\ZonedRecord;
use AdzerCMS\Core\Site\Zones;
use AdzerCMS\Core\Text\TextPlaces;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Lazy;
use Twig\Environment;

use function Symfony\Component\Clock\now;

#[Lazy]
final class Notifier
{
    private const HIDDEN = '••••••';
    private const CABINET = '@Core/notice/_cabinet.html.twig';

    public function __construct(
        private readonly Channels $channels,
        private readonly NoticeRepository $notices,
        private readonly QuietHours $quiet,
        private readonly EntityManagerInterface $em,
        private readonly Environment $twig,
        private readonly Language $language,
        private readonly TextPlaces $places,
        private readonly AdvertisingConsent $advertising,
        private readonly Zones $zones,
        private readonly Inbox $inbox,
    ) {
    }

    /** @param array<string, mixed> $context */
    public function notify(User $user, Event $event, array $context = [], ?string $item = null, ?\DateTimeImmutable $window = null, ?ContactKind $besides = null): ?Notice
    {
        return $this->reach($user, $this->past($besides, $this->channels->reaching($user)), $event, $context, self::idempotency($event, (string) $user->getId(), $item, $window), $event->awaited());
    }

    /**
     * @param array<string, mixed> $context
     * @param list<Attachment>     $attachments
     */
    public function notifyMail(User $user, Event $event, array $context = [], array $attachments = [], ?string $item = null, ?\DateTimeImmutable $window = null): ?Notice
    {
        $reaching = $this->toward(ContactKind::Email, $event->awaited() ? $user->getEmail() : $user->reachableContact(ContactKind::Email));

        return $this->reach($user, $reaching, $event, $context, self::idempotency($event, (string) $user->getId(), $item, $window), $event->awaited(), $attachments);
    }

    /**
     * @param list<User>           $users
     * @param array<string, mixed> $context
     *
     * @return list<Notice>
     */
    public function each(array $users, Event $event, array $context, ?string $item = null, ?Channel $only = null, ?\DateTimeImmutable $window = null, ?ContactKind $besides = null): array
    {
        $keys = array_map(static fn (User $user): ?string => self::idempotency($event, (string) $user->getId(), $item, $window), $users);
        $settled = $this->notices->known(self::named($keys));
        $due = array_filter($keys, static fn (?string $key): bool => !\in_array($key, $settled, true));
        $users = array_values(array_intersect_key($users, $due));
        $keys = array_values($due);
        if (null === $only) {
            $this->keep($users, $event, $context, $keys);
        }

        $notices = [];
        $unsubscribes = $this->unsubscribes($event, $users);
        foreach ($this->channels->reachingEach($users, $only) as $at => $reaching) {
            $notice = $this->deliver($users[$at], $this->past($besides, $reaching), $event, $context, $keys[$at], $event->awaited(), unsubscribes: $unsubscribes);
            if (null !== $notice) {
                $notices[] = $notice;
            }
        }

        return $notices;
    }

    public function message(User $user, string $subject, string $text, ?string $item = null): ?Notice
    {
        return $this->notify($user, CoreEvent::Message, ['subject' => $subject, 'text' => $text], $item);
    }

    /** @param array<string, mixed> $context */
    public function contact(string $contact, Event $event, array $context = [], ?User $user = null): ?Notice
    {
        $kind = ContactKind::of($contact);

        return $this->reach($user, $this->toward($kind, $kind->normalize($contact)), $event, $context, null, true, recorded: false);
    }

    /** @param array<string, mixed> $context */
    public function mail(?string $address, Event $event, array $context = [], ?string $item = null, ?\DateTimeImmutable $window = null, ?User $user = null, ?ZonedRecord $subject = null): ?Notice
    {
        $address = null === $address ? null : ContactKind::Email->normalize($address);
        $addressee = $address ?? $user?->getId();

        return null === $addressee
            ? null
            : $this->reach($user, $this->toward(ContactKind::Email, $address), $event, $context, self::idempotency($event, (string) $addressee, $item, $window), $event->awaited(), subject: $subject);
    }

    public function reachable(ContactKind $kind): bool
    {
        return null !== $this->channels->of($kind);
    }

    /** @return list<ContactKind> */
    public function reachableContacts(): array
    {
        return array_values(array_filter(ContactKind::cases(), $this->reachable(...)));
    }

    /** @return list<Notice> */
    public function release(): array
    {
        if ($this->quiet->holds()) {
            return [];
        }

        $deferred = $this->notices->deferred();
        foreach ($deferred as $notice) {
            $channel = $this->channels->ready($notice->getChannel());
            $letter = $notice->letter();
            $user = $notice->getUser();
            if (null === $channel) {
                $notice->fail(\sprintf('channel %s is not ready', $notice->getChannel()));
            } elseif (null !== $letter->unsubscribe && (null === $user || !$this->advertising->given($user))) {
                $notice->fail('the consent to advertising is withdrawn');
            } else {
                $this->send($channel, $notice, $letter);
            }
            $this->em->flush();
        }

        return $deferred;
    }

    /**
     * @param list<array{Channel, string}> $reaching
     *
     * @return list<array{Channel, string}>
     */
    private function past(?ContactKind $besides, array $reaching): array
    {
        $reached = null === $besides ? null : $this->channels->of($besides);

        return null === $reached ? $reaching : array_values(array_filter($reaching, static fn (array $pair): bool => $pair[0] !== $reached));
    }

    /** @return list<array{Channel, string}> */
    private function toward(ContactKind $kind, ?string $recipient): array
    {
        $channel = $this->channels->of($kind);

        return null === $channel || null === $recipient ? [] : [[$channel, $recipient]];
    }

    /**
     * @param list<array{Channel, string}> $reaching
     * @param array<string, mixed>         $context
     * @param list<Attachment>             $attachments
     */
    private function reach(?User $user, array $reaching, Event $event, array $context, ?string $idempotency, bool $awaited, array $attachments = [], bool $recorded = true, ?ZonedRecord $subject = null): ?Notice
    {
        if ([] !== $this->notices->known(self::named([$idempotency]))) {
            return null;
        }
        if ($recorded && null !== $user) {
            $this->keep([$user], $event, $context, [$idempotency], $subject);
        }

        return $this->deliver($user, $reaching, $event, $context, $idempotency, $awaited, $attachments, subject: $subject);
    }

    /**
     * @param list<User>           $users
     * @param array<string, mixed> $context
     * @param list<string|null>    $keys
     */
    private function keep(array $users, Event $event, array $context, array $keys, ?ZonedRecord $subject = null): void
    {
        if ([] !== self::secrets($context)) {
            return;
        }

        $held = $this->inbox->held(self::named($keys));
        $records = [];
        foreach ($users as $at => $user) {
            if (!\in_array($keys[$at], $held, true)) {
                $records[] = $this->spoken($user, $subject, $event, true, fn (): CabinetNotice => $this->record($user, $event, $context + ['user' => $user], $keys[$at]));
            }
        }
        $this->inbox->put($records);
    }

    /**
     * @param list<array{Channel, string}> $reaching
     * @param array<string, mixed>         $context
     * @param list<Attachment>             $attachments
     * @param array<int, string>|null      $unsubscribes
     */
    private function deliver(?User $user, array $reaching, Event $event, array $context, ?string $idempotency, bool $awaited, array $attachments = [], ?array $unsubscribes = null, ?ZonedRecord $subject = null): ?Notice
    {
        if ([] === $reaching) {
            return null;
        }

        $unsubscribes ??= $this->unsubscribes($event, [$user]);
        $unsubscribe = $unsubscribes[(int) $user?->getId()] ?? null;
        if (null !== $unsubscribes && null === $unsubscribe) {
            return null;
        }

        $secrets = self::secrets($context);
        $zone = $this->zone($subject ?? $user);
        $context += ['user' => $user];
        $quiet = !$awaited && [] === $secrets && $this->quiet->holds();
        $last = null;
        foreach ($reaching as [$channel, $recipient]) {
            $letter = $this->spoken($user, $subject, $event, $channel->markup(), fn (): Letter => $this->letter($channel, $event, $secrets + $context, $attachments, $unsubscribe));
            $last = new Notice($user, $event->key(), $channel->key(), $recipient, strtr($letter->text, array_fill_keys($secrets, self::HIDDEN)), $zone);
            $this->em->persist($last);
            if ($quiet) {
                $last->defer($letter);
            } else {
                $this->em->flush();
                $this->send($channel, $last, $letter);
            }
            if (Status::Failed !== $last->getStatus()) {
                $last->settle($idempotency);
                break;
            }
        }
        $this->em->flush();

        return $last;
    }

    /**
     * @param list<User|null> $users
     *
     * @return array<int, string>|null
     */
    private function unsubscribes(Event $event, array $users): ?array
    {
        $zones = [];
        foreach ($users as $user) {
            $zones[$user?->getZone() ?? ''][] = $user;
        }

        $urls = null;
        foreach ($zones as $zone => $own) {
            $links = $this->zones->within('' === $zone ? null : $zone, fn (): ?array => $this->advertising->unsubscribes($event, $own));
            if (null === $links) {
                return null;
            }
            $urls = ($urls ?? []) + $links;
        }

        return $urls;
    }

    private function send(Channel $channel, Notice $notice, Letter $letter): void
    {
        try {
            $this->zones->within($notice->getZone(), static fn () => $channel->send($notice->getRecipient(), $letter, $notice->getId()));
            $notice->sent();
        } catch (Undelivered $failure) {
            $notice->fail($failure->getMessage());
        }
    }

    /**
     * @template T
     *
     * @param \Closure(): T $render
     *
     * @return T
     */
    private function spoken(?User $user, ?ZonedRecord $subject, Event $event, bool $markup, \Closure $render): mixed
    {
        return $this->zones->within(
            $this->zone($subject ?? $user),
            fn (): mixed => $this->language->speak($user, fn (): mixed => $this->places->notice($event->key(), $markup, $render), $subject),
        );
    }

    private function zone(?ZonedRecord $record): ?string
    {
        return null === $record ? $this->zones->current() : $record->getZone();
    }

    /** @param array<string, mixed> $context */
    private function record(User $user, Event $event, array $context, ?string $idempotency): CabinetNotice
    {
        $context['frame'] = self::CABINET;
        $template = $this->twig->load($event->template().'.html.twig');

        return new CabinetNotice($user, self::plain($template->renderBlock('title', $context)), trim($template->render($context)), $idempotency);
    }

    /**
     * @param array<string, mixed> $context
     * @param list<Attachment>     $attachments
     */
    private function letter(Channel $channel, Event $event, array $context, array $attachments, ?string $unsubscribe): Letter
    {
        $refusal = null === $unsubscribe ? '' : "\n\n".trim($this->twig->render('@Core/notice/unsubscribe.txt.twig', ['unsubscribe' => $unsubscribe]));
        if (!$channel->markup()) {
            return new Letter('', trim($this->twig->render($event->template().'.txt.twig', $context)).$refusal, '', unsubscribe: $unsubscribe);
        }

        $context += ['unsubscribe' => $unsubscribe];
        $template = $this->twig->load($event->template().'.html.twig');

        return new Letter(
            self::plain($template->renderBlock('subject', $context)),
            self::plain($template->renderBlock('text', $context)).$refusal,
            $template->render($context),
            $attachments,
            $unsubscribe,
        );
    }

    private static function plain(string $html): string
    {
        return trim(html_entity_decode($html, \ENT_QUOTES | \ENT_HTML5, 'UTF-8'));
    }

    /**
     * @param array<string, mixed> $context
     *
     * @return array<string, string>
     */
    private static function secrets(array $context): array
    {
        return array_map(static fn (Secret $secret): string => $secret->value, array_filter($context, static fn (mixed $value): bool => $value instanceof Secret));
    }

    /**
     * @param list<string|null> $keys
     *
     * @return list<string>
     */
    private static function named(array $keys): array
    {
        return array_values(array_filter($keys, is_string(...)));
    }

    private static function idempotency(Event $event, string $addressee, ?string $item, ?\DateTimeImmutable $window): ?string
    {
        return null === $item
            ? null
            : hash('sha256', implode("\0", [$event->key(), $addressee, ($window ?? now())->format('Y-m-d'), $item]));
    }
}

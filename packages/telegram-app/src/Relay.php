<?php

declare(strict_types=1);

namespace AdzerCMS\TelegramApp;

use AdzerCMS\Contracts\Login\ProfileReceiver;
use AdzerCMS\Contracts\Login\ProfileSender;
use AdzerCMS\TelegramApp\Controller\EntryController;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

use function Symfony\Component\Clock\now;

final readonly class Relay
{
    private const DATA = 'tgWebAppData';
    private const THEME = 'tgWebAppThemeParams';

    /**
     * @param iterable<ProfileSender>   $senders
     * @param iterable<ProfileReceiver> $receivers
     */
    public function __construct(
        #[AutowireIterator(ProfileSender::class)]
        private iterable $senders,
        #[AutowireIterator(ProfileReceiver::class)]
        private iterable $receivers,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function site(string $start): ?string
    {
        return $this->sender($start)[1] ?? null;
    }

    public function away(Launch $launch, string $theme): ?string
    {
        $found = $this->sender($launch->start);
        if (null === $found) {
            return null;
        }

        [$sender, $site] = $found;
        $address = $site.$this->urls->generate(EntryController::ENTRY);

        return $address.'#'.http_build_query([self::DATA => $sender->token($launch->profile, $address), self::THEME => $theme]);
    }

    public function link(): ?string
    {
        foreach ($this->receivers as $receiver) {
            $link = $receiver->link();
            if (null !== $link) {
                return $link;
            }
        }

        return null;
    }

    public function received(string $token): ?Launch
    {
        $address = $this->urls->generate(EntryController::ENTRY, [], UrlGeneratorInterface::ABSOLUTE_URL);
        foreach ($this->receivers as $receiver) {
            $profile = $receiver->profile($token, $address);
            if (null !== $profile) {
                return new Launch($profile, true, now()->getTimestamp());
            }
        }

        return null;
    }

    /** @return array{ProfileSender, string}|null */
    private function sender(string $start): ?array
    {
        if ('' === $start) {
            return null;
        }
        foreach ($this->senders as $sender) {
            $site = $sender->site($start);
            if (null !== $site) {
                return [$sender, $site];
            }
        }

        return null;
    }
}

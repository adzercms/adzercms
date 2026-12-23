<?php

declare(strict_types=1);

namespace AdzerCMS\TelegramApp\Tests\Fixture;

use AdzerCMS\Contracts\Login\Profile;
use AdzerCMS\Contracts\Login\ProfileReceiver;
use AdzerCMS\Contracts\Login\ProfileSender;

final class Neighbour implements ProfileSender, ProfileReceiver
{
    public const SITE = 'https://neighbour.example';
    public const START = 'neighbour_example';
    public const LINK = 'https://t.me/shared_bot?startapp=localhost';

    public bool $shared = false;

    public function site(string $start): ?string
    {
        return self::START === $start ? self::SITE : null;
    }

    public function token(Profile $profile, string $address): string
    {
        return $profile->id.' '.$address;
    }

    public function link(): ?string
    {
        return $this->shared ? self::LINK : null;
    }

    public function profile(string $token, string $address): ?Profile
    {
        [$id, $audience] = explode(' ', $token, 2) + [1 => ''];

        return $this->shared && $address === $audience ? new Profile($id, account: '@'.$id) : null;
    }
}

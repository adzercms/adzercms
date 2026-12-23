<?php

declare(strict_types=1);

namespace AdzerCMS\Contracts\Login;

interface ProfileSender
{
    public function site(string $start): ?string;

    public function token(Profile $profile, string $address): string;
}

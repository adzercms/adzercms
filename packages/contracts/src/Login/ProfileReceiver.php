<?php

declare(strict_types=1);

namespace AdzerCMS\Contracts\Login;

interface ProfileReceiver
{
    public function link(): ?string;

    public function profile(string $token, string $address): ?Profile;
}

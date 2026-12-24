<?php

declare(strict_types=1);

namespace AdzerCMS\Contracts\Notice;

use AdzerCMS\Contracts\Module\Credentials;

interface BotPosts extends BotGateway
{
    public function channel(string $address): ?string;

    /** @throws BotFailed */
    public function post(Credentials $credentials, string $channel, Post $post): ?string;
}

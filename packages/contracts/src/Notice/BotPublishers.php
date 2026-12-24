<?php

declare(strict_types=1);

namespace AdzerCMS\Contracts\Notice;

use AdzerCMS\Contracts\Module\Credentials;

interface BotPublishers extends BotPosts
{
    /**
     * @return list<string>
     *
     * @throws BotFailed
     */
    public function publishers(Credentials $credentials, string $channel): array;
}

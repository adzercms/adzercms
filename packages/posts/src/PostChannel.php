<?php

declare(strict_types=1);

namespace AdzerCMS\Posts;

use AdzerCMS\Contracts\Module\Credentials;
use AdzerCMS\Contracts\Module\Switchable;
use AdzerCMS\Contracts\Notice\Post;
use Symfony\Contracts\Translation\TranslatableInterface;

interface PostChannel extends Switchable
{
    public function name(): TranslatableInterface;

    /** @throws PostFailed */
    public function publish(Credentials $credentials, Post $post, string $key): ?string;
}

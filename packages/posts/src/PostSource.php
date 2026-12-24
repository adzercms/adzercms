<?php

declare(strict_types=1);

namespace AdzerCMS\Posts;

use AdzerCMS\Contracts\Notice\Post;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag]
interface PostSource
{
    public function key(): string;

    public function post(string $record): ?Post;
}

<?php

declare(strict_types=1);

namespace AdzerCMS\Posts\Tests\Fixture;

use AdzerCMS\Contracts\Notice\Post;
use AdzerCMS\Posts\PostSource;

final class Diary implements PostSource
{
    /** @var array<array-key, Post> */
    public array $records = [];

    public function key(): string
    {
        return 'diary';
    }

    public function post(string $record): ?Post
    {
        return $this->records[$record] ?? null;
    }
}

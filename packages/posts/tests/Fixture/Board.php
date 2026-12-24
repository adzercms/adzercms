<?php

declare(strict_types=1);

namespace AdzerCMS\Posts\Tests\Fixture;

use AdzerCMS\Contracts\Module\Credentials;
use AdzerCMS\Contracts\Notice\Post;
use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Posts\PostChannel;
use AdzerCMS\Posts\PostFailed;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

final class Board implements PostChannel
{
    public const NAME = 'Notice board';
    public const PLACE = 'place';
    public const ADDRESS = 'https://board.example.org/';

    /** @var array<string, PostFailed|\DomainException> */
    public array $failures = [];

    /** @var list<array{string, string, string, list<string>}> */
    public array $posts = [];

    public function credentials(): array
    {
        return [new Field(self::PLACE, t('Place'), required: true)];
    }

    public function name(): TranslatableInterface
    {
        return t(self::NAME);
    }

    public function publish(Credentials $credentials, Post $post, string $key): string
    {
        if (isset($this->failures[$post->title])) {
            throw $this->failures[$post->title];
        }
        $this->posts[] = [$credentials->get(self::PLACE), $key, $post->message(4096), array_map(static fn (string $photo): string => (string) mime_content_type($photo), $post->photos)];

        return self::ADDRESS.\count($this->posts);
    }
}

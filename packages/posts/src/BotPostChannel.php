<?php

declare(strict_types=1);

namespace AdzerCMS\Posts;

use AdzerCMS\Contracts\Module\Credentials;
use AdzerCMS\Contracts\Notice\BotFailed;
use AdzerCMS\Contracts\Notice\BotPosts;
use AdzerCMS\Contracts\Notice\Post;
use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Contracts\Setting\Guided;
use AdzerCMS\Contracts\Setting\Rule;
use AdzerCMS\Core\Module\Switches;

use function Symfony\Component\Translation\t;

abstract class BotPostChannel implements PostChannel, Guided, Rule
{
    public const ADDRESS = 'address';

    public function __construct(
        private readonly BotPosts $bot,
        private readonly Switches $switches,
    ) {
    }

    public function credentials(): array
    {
        return [$this->address()];
    }

    public function check(Field $field, string $value): ?Refusal
    {
        return $field->name !== $this->switches->setting($this, $this->address())->name || null !== $this->bot->channel($value)
            ? null
            : new Refusal(t('posts.bot.address_invalid', ['channel' => $this->name()]));
    }

    public function publish(Credentials $credentials, Post $post, string $key): ?string
    {
        $channel = $this->bot->channel($credentials->get(self::ADDRESS)) ?? throw new PostFailed(t('posts.bot.address_invalid', ['channel' => $this->name()]));
        [, $access] = $this->switches->first($this->bot::class) ?? throw new PostFailed(t('posts.bot.off'));
        try {
            return $this->bot->post($access, $channel, $post);
        } catch (BotFailed $failure) {
            $reason = match (true) {
                $failure->silent => t('posts.interrupted'),
                $failure->again => t('posts.bot.busy', ['reason' => $failure->getMessage()]),
                default => t('posts.bot.refused', ['reason' => $failure->getMessage()]),
            };

            throw new PostFailed($reason, $failure->again, $failure);
        }
    }

    private function address(): Field
    {
        return new Field(self::ADDRESS, t('posts.bot.address'), required: true);
    }
}

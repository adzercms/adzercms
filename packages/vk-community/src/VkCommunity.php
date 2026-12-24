<?php

declare(strict_types=1);

namespace AdzerCMS\VkCommunity;

use AdzerCMS\Contracts\Module\Credentials;
use AdzerCMS\Contracts\Notice\Post;
use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Contracts\Setting\Guided;
use AdzerCMS\Contracts\Setting\Type;
use AdzerCMS\Posts\PostChannel;
use AdzerCMS\Posts\PostFailed;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

final readonly class VkCommunity implements PostChannel, Guided
{
    public const API = 'https://api.vk.ru/method/';
    public const TOKEN = 'token';

    private const VERSION = '5.199';
    private const WALL = 'https://vk.ru/wall-%d_%d';
    private const TEXT = 15_000;
    private const TIMEOUT = 15.0;
    private const PASSING = [1, 6, 10];

    public function __construct(private HttpClientInterface $http)
    {
    }

    public function credentials(): array
    {
        return [new Field(self::TOKEN, t('vkcommunity.token'), Type::Secret, required: true)];
    }

    public function guide(): array
    {
        return [t('vkcommunity.guide.community'), t('vkcommunity.guide.key'), t('vkcommunity.guide.token')];
    }

    public function name(): TranslatableInterface
    {
        return t('vkcommunity.name');
    }

    public function publish(Credentials $credentials, Post $post, string $key): ?string
    {
        $token = $credentials->get(self::TOKEN);
        $community = $this->api($token, 'groups.getById')['groups'][0]['id'] ?? null;
        if (!\is_int($community)) {
            throw new PostFailed(t('vkcommunity.foreign_key'));
        }

        $id = $this->api($token, 'wall.post', [
            'owner_id' => -$community,
            'from_group' => 1,
            'message' => (new Post($post->title, $post->text))->message(self::TEXT),
            'guid' => $key,
        ] + (null === $post->address ? [] : ['attachments' => $post->address]))['post_id'] ?? null;

        return \is_int($id) ? \sprintf(self::WALL, $community, $id) : null;
    }

    /**
     * @param array<string, int|string> $parameters
     *
     * @return array<mixed>
     */
    private function api(string $token, string $method, array $parameters = []): array
    {
        try {
            $answer = $this->http->request('POST', self::API.$method, [
                'auth_bearer' => $token,
                'body' => $parameters + ['v' => self::VERSION],
                'timeout' => self::TIMEOUT,
            ])->toArray();
        } catch (ExceptionInterface $failure) {
            throw new PostFailed(t('vkcommunity.unavailable', ['reason' => $failure->getMessage()]), again: true, previous: $failure);
        }

        $error = $answer['error'] ?? null;
        if (\is_array($error)) {
            throw new PostFailed(t('vkcommunity.refused', ['reason' => \sprintf('%s (%s)', (string) ($error['error_msg'] ?? ''), (string) ($error['error_code'] ?? ''))]), \in_array($error['error_code'] ?? null, self::PASSING, true));
        }

        return \is_array($answer['response'] ?? null) ? $answer['response'] : [];
    }
}

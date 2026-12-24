<?php

declare(strict_types=1);

namespace AdzerCMS\TelegramBot;

use AdzerCMS\Contracts\Module\Credentials;
use AdzerCMS\Contracts\Notice\BotFailed;
use AdzerCMS\Contracts\Notice\BotPublishers;
use AdzerCMS\Contracts\Notice\Post;
use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Contracts\Setting\Guided;
use AdzerCMS\Contracts\Setting\Type;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

use function Symfony\Component\Translation\t;

final readonly class TelegramBotGateway implements BotPublishers, Guided
{
    public const API = 'https://api.telegram.org/bot%s/%s';
    public const SERVICE = 'telegram';

    private const ORIGIN = 'https://t.me/';
    private const CLOSED = '-100';
    private const TIMEOUT = 15.0;
    private const UPLOAD_TIMEOUT = 300.0;
    private const TEXT = 4096;
    private const CAPTION = 1024;
    private const ALBUM = 10;
    private const CLIPS = ['video/mp4' => 'mp4'];
    private const CLIP = 50_000_000;

    public function __construct(private HttpClientInterface $http)
    {
    }

    public function credentials(): array
    {
        return [new Field(self::TOKEN, t('core.bot.token'), Type::Secret, required: true)];
    }

    public function guide(): array
    {
        return [t('telegrambot.guide.bot'), t('telegrambot.guide.token')];
    }

    public function service(): string
    {
        return self::SERVICE;
    }

    public function send(Credentials $credentials, string $recipient, string $text): void
    {
        $this->api($credentials, 'sendMessage', ['json' => ['chat_id' => $recipient, 'text' => $text]]);
    }

    public function channel(string $address): ?string
    {
        return match (true) {
            1 === preg_match('~^(?:https?://)?t\.me/c/(\d+)(?:/\d+)*/?$~', $address, $found) => self::CLOSED.$found[1],
            1 === preg_match('~^(?:@|(?:https?://)?t\.me/)([a-z]\w{3,31})(?:/\d+)?/?$~i', $address, $found) => '@'.$found[1],
            default => null,
        };
    }

    public function post(Credentials $credentials, string $channel, Post $post): ?string
    {
        $media = $post->media(self::ALBUM, self::CLIPS, self::CLIP);
        $sent = match (\count($media)) {
            0 => $this->message($credentials, $channel, $post),
            1 => $this->single($credentials, $channel, $post, ...$media[0]),
            default => $this->album($credentials, $channel, $post, $media),
        };
        $id = $sent['message_id'] ?? null;
        $chat = \is_array($sent['chat'] ?? null) ? $sent['chat'] : [];
        $place = $chat['username'] ?? 'c/'.substr((string) ($chat['id'] ?? ''), \strlen(self::CLOSED));

        return \is_int($id) && \is_string($place) ? self::ORIGIN.$place.'/'.$id : null;
    }

    public function publishers(Credentials $credentials, string $channel): array
    {
        $able = [];
        foreach ($this->api($credentials, 'getChatAdministrators', ['json' => ['chat_id' => $channel]]) as $member) {
            if (\is_array($member) && \is_array($member['user'] ?? null) && ('creator' === ($member['status'] ?? null) || true === ($member['can_post_messages'] ?? null))) {
                $able[] = (string) ($member['user']['id'] ?? '');
            }
        }
        $bot = explode(':', $credentials->get(self::TOKEN))[0];
        if (!\in_array($bot, $able, true)) {
            throw new BotFailed('the Telegram bot has no right to post in the channel');
        }

        return array_values(array_diff($able, [$bot]));
    }

    /** @return array<mixed> */
    private function message(Credentials $credentials, string $channel, Post $post): array
    {
        $body = ['chat_id' => $channel, 'text' => $post->message(self::TEXT)];
        if (null !== $post->address) {
            $body['link_preview_options'] = ['url' => $post->address, 'prefer_large_media' => true];
        }

        return $this->api($credentials, 'sendMessage', ['json' => $body]);
    }

    /**
     * @param Post::PHOTO|Post::VIDEO $type
     * @param resource                $file
     *
     * @return array<mixed>
     */
    private function single(Credentials $credentials, string $channel, Post $post, string $type, $file): array
    {
        return $this->upload($credentials, Post::VIDEO === $type ? 'sendVideo' : 'sendPhoto', [
            'chat_id' => $channel,
            'caption' => $post->message(self::CAPTION),
            $type => $file,
        ] + (Post::VIDEO === $type ? ['supports_streaming' => 'true'] : []));
    }

    /**
     * @param non-empty-list<array{Post::PHOTO|Post::VIDEO, resource}> $media
     *
     * @return array<mixed>
     */
    private function album(Credentials $credentials, string $channel, Post $post, array $media): array
    {
        $items = [];
        $files = [];
        foreach ($media as $at => [$type, $file]) {
            $items[] = ['type' => $type, 'media' => 'attach://file'.$at] + (Post::VIDEO === $type ? ['supports_streaming' => true] : []);
            $files['file'.$at] = $file;
        }
        $items[0]['caption'] = $post->message(self::CAPTION);
        $sent = $this->upload($credentials, 'sendMediaGroup', ['chat_id' => $channel, 'media' => json_encode($items, \JSON_THROW_ON_ERROR)] + $files)[0] ?? null;

        return \is_array($sent) ? $sent : [];
    }

    /**
     * @param array<string, string|resource> $body
     *
     * @return array<mixed>
     */
    private function upload(Credentials $credentials, string $method, array $body): array
    {
        return $this->api($credentials, $method, ['body' => $body, 'timeout' => self::UPLOAD_TIMEOUT]);
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array<mixed>
     */
    private function api(Credentials $credentials, string $method, array $options): array
    {
        $token = $credentials->get(self::TOKEN);
        try {
            $answer = $this->http->request('POST', \sprintf(self::API, $token, $method), $options + ['timeout' => self::TIMEOUT]);
            $status = $answer->getStatusCode();
            $body = $answer->toArray(false);
        } catch (ExceptionInterface $failure) {
            throw new BotFailed(\sprintf('the Telegram bot did not answer: %s', str_replace($token, '***', $failure->getMessage())), silent: true);
        }

        if ($status < 200 || $status >= 300 || false === ($body['ok'] ?? true)) {
            throw new BotFailed(\sprintf('the Telegram bot refused to send: %s', (string) ($body['description'] ?? $status)), again: 429 === $status || $status >= 500);
        }

        return \is_array($body['result'] ?? null) ? $body['result'] : [];
    }
}

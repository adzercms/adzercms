<?php

declare(strict_types=1);

namespace AdzerCMS\MaxBot;

use AdzerCMS\Contracts\Module\Credentials;
use AdzerCMS\Contracts\Notice\BotEvents;
use AdzerCMS\Contracts\Notice\BotFailed;
use AdzerCMS\Contracts\Notice\BotPosts;
use AdzerCMS\Contracts\Notice\Incoming;
use AdzerCMS\Contracts\Notice\Post;
use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Contracts\Setting\Guided;
use AdzerCMS\Contracts\Setting\Type;
use Symfony\Component\Clock\Clock;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

use function Symfony\Component\Translation\t;

final readonly class MaxBotGateway implements BotEvents, BotPosts, Guided
{
    public const API = 'https://platform-api2.max.ru';
    public const SECRET_HEADER = 'X-Max-Bot-Api-Secret';
    public const SERVICE = 'maxbot';

    private const ORIGIN = 'https://max.ru';
    private const START = self::ORIGIN.'/%s?start=%s';
    private const CREATED = 'message_created';
    private const STARTED = 'bot_started';
    private const EVENTS = [self::STARTED, self::CREATED];
    private const MESSAGES = '/messages';
    private const TIMEOUT = 15.0;
    private const UPLOAD_TIMEOUT = 300.0;
    private const TEXT = 4000;
    private const ATTACHMENTS = 12;
    private const UPLOADS = [Post::PHOTO => 'image', Post::VIDEO => 'video'];
    private const CLIPS = ['video/mp4' => 'mp4', 'video/quicktime' => 'mov', 'video/webm' => 'webm', 'video/x-matroska' => 'mkv'];
    private const CLIP = 250_000_000;
    private const UNREADY = 'attachment.not.ready';
    private const PATIENCE = 64;

    public function __construct(private HttpClientInterface $http)
    {
    }

    public function credentials(): array
    {
        return [new Field(self::TOKEN, t('core.bot.token'), Type::Secret, required: true)];
    }

    public function guide(): array
    {
        return [t('maxbot.guide.profile'), t('maxbot.guide.bot'), t('maxbot.guide.moderation'), t('maxbot.guide.token')];
    }

    public function service(): string
    {
        return self::SERVICE;
    }

    public function send(Credentials $credentials, string $recipient, string $text): void
    {
        $this->api($credentials, 'POST', self::MESSAGES.'?user_id='.urlencode($recipient), ['text' => $text, 'notify' => true]);
    }

    public function channel(string $address): ?string
    {
        return 1 === preg_match('~^(?:(?:https?://)?web\.max\.ru/)?(-\d+)(?:[/?#]|$)~', $address, $found) ? $found[1] : null;
    }

    public function post(Credentials $credentials, string $channel, Post $post): ?string
    {
        $attachments = [];
        foreach ($post->media(self::ATTACHMENTS, self::CLIPS, self::CLIP) as [$type, $file]) {
            $attachments[] = ['type' => self::UPLOADS[$type], 'payload' => $this->upload($credentials, $type, $file)];
        }

        $message = ['text' => $post->message(self::TEXT)] + ([] === $attachments ? [] : ['attachments' => $attachments]);
        [$status, $content] = $this->ask($credentials, 'POST', self::MESSAGES.'?chat_id='.$channel, $message);
        for ($pause = 1; self::UNREADY === ($content['code'] ?? null) && $pause <= self::PATIENCE; $pause *= 2) {
            Clock::get()->sleep($pause);
            [$status, $content] = $this->ask($credentials, 'POST', self::MESSAGES.'?chat_id='.$channel, $message);
        }
        $sent = self::accepted($status, $content)['message'] ?? null;

        return \is_array($sent) && \is_string($sent['url'] ?? null) ? $sent['url'] : null;
    }

    public function origin(): string
    {
        return self::ORIGIN;
    }

    public function startLink(Credentials $credentials, string $code): string
    {
        $name = $this->api($credentials, 'GET', '/me')['username'] ?? null;

        return \is_string($name) && '' !== $name
            ? \sprintf(self::START, rawurlencode($name), rawurlencode($code))
            : throw new BotFailed('the MAX bot gave no username');
    }

    public function subscribe(Credentials $credentials, string $url, string $secret): void
    {
        foreach ($this->api($credentials, 'GET', '/subscriptions')['subscriptions'] ?? [] as $subscription) {
            if (!\is_array($subscription) || ($subscription['url'] ?? null) !== $url) {
                continue;
            }
            $types = $subscription['update_types'] ?? null;
            if (!\is_array($types) || [] === array_diff(self::EVENTS, $types)) {
                return;
            }
            $this->api($credentials, 'DELETE', '/subscriptions?url='.rawurlencode($url));
        }

        $this->api($credentials, 'POST', '/subscriptions', ['url' => $url, 'secret' => $secret, 'update_types' => self::EVENTS]);
    }

    public function authentic(Request $request, string $secret): bool
    {
        return hash_equals($secret, (string) $request->headers->get(self::SECRET_HEADER));
    }

    public function incoming(array $update): ?Incoming
    {
        $message = \is_array($update['message'] ?? null) ? $update['message'] : [];
        [$text, $sender] = match ($update['update_type'] ?? null) {
            self::STARTED => [$update['payload'] ?? null, $update['user'] ?? null],
            self::CREATED => [$message['body']['text'] ?? null, $message['sender'] ?? null],
            default => [null, null],
        };
        $id = \is_array($sender) ? $sender['user_id'] ?? null : null;

        return \is_string($text) && \is_array($sender) && is_numeric($id) ? new Incoming($text, (string) $id, self::who($sender)) : null;
    }

    /** @param array<mixed> $sender */
    private static function who(array $sender): ?string
    {
        $username = $sender['username'] ?? null;
        if (\is_string($username) && '' !== $username) {
            return '@'.$username;
        }
        $name = trim(\sprintf('%s %s', $sender['first_name'] ?? '', $sender['last_name'] ?? ''));

        return '' === $name ? null : $name;
    }

    /**
     * @param Post::PHOTO|Post::VIDEO $type
     * @param resource                $file
     *
     * @return array<string, mixed>
     */
    private function upload(Credentials $credentials, string $type, $file): array
    {
        $place = $this->api($credentials, 'POST', '/uploads?type='.self::UPLOADS[$type]);
        try {
            $answer = $this->http->request('POST', self::store($place['url'] ?? null), ['body' => ['data' => $file], 'timeout' => self::UPLOAD_TIMEOUT]);
            $status = $answer->getStatusCode();
            $content = $answer->getContent(false);
        } catch (ExceptionInterface $failure) {
            throw new BotFailed(\sprintf('MAX did not take the file: %s', $failure->getMessage()), again: true, previous: $failure);
        }
        self::accepted($status, []);

        [$key, $taken] = Post::VIDEO === $type ? ['token', $place] : ['photos', json_decode($content, true)];

        return \is_array($taken) && [] !== ($taken[$key] ?? []) ? [$key => $taken[$key]] : throw new BotFailed(\sprintf('MAX did not take the file: %s', mb_substr($content, 0, 200)));
    }

    /** @psalm-taint-escape ssrf */
    private static function store(mixed $url): string
    {
        return \is_string($url) && false !== filter_var($url, \FILTER_VALIDATE_URL) && 1 === preg_match('~^https://(?:[a-z\d-]+\.)+[a-z]+[:/]~i', $url)
            ? $url
            : throw new BotFailed('MAX gave no address for the file');
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array<mixed>
     */
    private function api(Credentials $credentials, string $method, string $path, array $body = []): array
    {
        return self::accepted(...$this->ask($credentials, $method, $path, $body));
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array{int, array<mixed>}
     */
    private function ask(Credentials $credentials, string $method, string $path, array $body = []): array
    {
        $options = ['headers' => ['Authorization' => $credentials->get(self::TOKEN)], 'timeout' => self::TIMEOUT];
        if ([] !== $body) {
            $options['json'] = $body;
        }

        try {
            $answer = $this->http->request($method, self::API.$path, $options);

            return [$answer->getStatusCode(), $answer->toArray(false)];
        } catch (ExceptionInterface $failure) {
            $sending = str_starts_with($path, self::MESSAGES);

            throw new BotFailed(\sprintf('the MAX bot did not answer: %s', $failure->getMessage()), again: !$sending, silent: $sending, previous: $failure);
        }
    }

    /**
     * @param array<mixed> $content
     *
     * @return array<mixed>
     */
    private static function accepted(int $status, array $content): array
    {
        return $status >= 200 && $status < 300 && false !== ($content['success'] ?? true) && self::UNREADY !== ($content['code'] ?? null)
            ? $content
            : throw new BotFailed(\sprintf('the MAX bot refused: %s', (string) ($content['message'] ?? $status)), again: 429 === $status || $status >= 500 || self::UNREADY === ($content['code'] ?? null));
    }
}

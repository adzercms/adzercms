<?php

declare(strict_types=1);

namespace AdzerCMS\Expo;

use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Contracts\Setting\Guided;
use AdzerCMS\Contracts\Setting\Type;
use AdzerCMS\Core\Setting\Settings;
use AdzerCMS\Mobile\Message;
use AdzerCMS\Mobile\PushDelivery;
use AdzerCMS\Mobile\PushFailed;
use AdzerCMS\Mobile\Receipts;
use AdzerCMS\Mobile\Tickets;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\HttpExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

use function Symfony\Component\Translation\t;

final readonly class ExpoPush implements PushDelivery, Guided
{
    public const API = 'https://exp.host/--/api/v2/push/';
    public const ACCESS_TOKEN = 'push.expo.access_token';
    public const MESSAGES = 100;
    public const GONE = 'DeviceNotRegistered';

    private const TOKEN = '/^Expo(nent)?PushToken\[[^\]]+\]$/';
    private const TIMEOUT = 10.0;
    private const OK = 'ok';

    public function __construct(private HttpClientInterface $http, private Settings $settings)
    {
    }

    public function settingFields(): array
    {
        return [new Field(self::ACCESS_TOKEN, t('expo.access_token'), Type::Secret, true)];
    }

    public function guide(): array
    {
        return [t('expo.guide.token'), t('expo.guide.security')];
    }

    public function ready(): bool
    {
        return '' !== $this->settings->get(self::ACCESS_TOKEN);
    }

    public function accepts(string $token): bool
    {
        return 1 === preg_match(self::TOKEN, $token);
    }

    public function portion(): int
    {
        return self::MESSAGES;
    }

    public function send(array $tokens, Message $message): Tickets
    {
        $tickets = $this->call('send', array_map(static fn (string $token): array => array_filter([
            'to' => $token,
            'title' => $message->title,
            'body' => $message->body,
            'data' => [] === $message->data ? null : $message->data,
        ], static fn (mixed $value): bool => '' !== $value && null !== $value), $tokens));

        $receipts = $gone = $refusals = [];
        foreach ($tokens as $at => $token) {
            $ticket = \is_array($tickets[$at] ?? null) ? $tickets[$at] : [];
            $refusal = self::refusal($ticket);
            if (self::GONE === $refusal) {
                $gone[] = $token;
            } elseif (null !== $refusal) {
                $refusals[$token] = $refusal;
            } elseif (\is_string($ticket['id'] ?? null)) {
                $receipts[$token] = $ticket['id'];
            }
        }

        return new Tickets($receipts, $gone, $refusals);
    }

    public function receipts(array $receipts): Receipts
    {
        $delivered = $gone = $refusals = [];
        foreach ($this->call('getReceipts', ['ids' => $receipts]) as $receipt => $answer) {
            $receipt = (string) $receipt;
            $refusal = self::refusal(\is_array($answer) ? $answer : []);
            if (self::GONE === $refusal) {
                $gone[] = $receipt;
            } elseif (null !== $refusal) {
                $refusals[$receipt] = $refusal;
            } else {
                $delivered[] = $receipt;
            }
        }

        return new Receipts($delivered, $gone, $refusals);
    }

    /**
     * @param array<mixed> $body
     *
     * @return array<mixed>
     *
     * @throws PushFailed
     */
    private function call(string $method, array $body): array
    {
        try {
            $data = $this->http->request('POST', self::API.$method, [
                'auth_bearer' => $this->settings->get(self::ACCESS_TOKEN),
                'headers' => ['Accept' => 'application/json'],
                'json' => $body,
                'timeout' => self::TIMEOUT,
                'max_duration' => self::TIMEOUT,
            ])->toArray()['data'] ?? null;
        } catch (HttpExceptionInterface $refusal) {
            throw new PushFailed(\sprintf('Expo refused %s with %d %s', $method, $refusal->getResponse()->getStatusCode(), implode(', ', self::codes($refusal->getResponse()))), 0, $refusal);
        } catch (ExceptionInterface $failure) {
            throw new PushFailed(\sprintf('Expo did not answer %s: %s', $method, $failure->getMessage()), 0, $failure);
        }

        return \is_array($data) ? $data : throw new PushFailed(\sprintf('Expo answered %s without data', $method));
    }

    /** @return list<string> */
    private static function codes(ResponseInterface $response): array
    {
        try {
            $answer = json_decode($response->getContent(false), true);
        } catch (ExceptionInterface) {
            return [];
        }
        $errors = \is_array($answer) && \is_array($answer['errors'] ?? null) ? $answer['errors'] : [];

        return array_values(array_filter(array_map(static fn (mixed $error): mixed => \is_array($error) ? $error['code'] ?? null : null, $errors), \is_string(...)));
    }

    /** @param array<mixed> $answer */
    private static function refusal(array $answer): ?string
    {
        if (self::OK === ($answer['status'] ?? null)) {
            return null;
        }

        $code = \is_array($answer['details'] ?? null) ? $answer['details']['error'] ?? null : null;

        return \is_string($code) ? $code : 'Expo gave no reason';
    }
}

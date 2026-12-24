<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Notice\Fixture\Buzzer;

use AdzerCMS\Contracts\Module\Credentials;
use AdzerCMS\Contracts\Notice\BotEvents;
use AdzerCMS\Contracts\Notice\Incoming;
use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Contracts\Setting\Type;
use Symfony\Component\HttpFoundation\Request;

use function Symfony\Component\Translation\t;

final class BuzzerGateway implements BotEvents
{
    public const SETTINGS = 'bot.buzzer.';
    public const SERVICE = 'reception';
    public const ORIGIN = 'https://buzzer.example';

    public function credentials(): array
    {
        return [new Field(self::TOKEN, t('Buzzer token'), Type::Secret, required: true)];
    }

    public function service(): string
    {
        return self::SERVICE;
    }

    public function send(Credentials $credentials, string $recipient, string $text): void
    {
    }

    public function origin(): string
    {
        return self::ORIGIN;
    }

    public function startLink(Credentials $credentials, string $code): string
    {
        return self::ORIGIN.'/'.$code;
    }

    public function subscribe(Credentials $credentials, string $url, string $secret): void
    {
    }

    public function authentic(Request $request, string $secret): bool
    {
        return true;
    }

    public function incoming(array $update): Incoming
    {
        return new Incoming((string) $update['text'], (string) $update['sender'], null);
    }
}

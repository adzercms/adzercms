<?php

declare(strict_types=1);

namespace AdzerCMS\TelegramApp;

use AdzerCMS\Contracts\Login\Answer;
use AdzerCMS\Contracts\Login\Profile;
use AdzerCMS\Contracts\Notice\BotGateway;
use AdzerCMS\Core\Module\Switches;

final readonly class InitData
{
    private const KEY = 'e7bf03a2fa4602af4580703d88dda5bb59f32ed8b02a56c187fe7d34caed242d';
    private const SUBJECT = 'WebAppData';
    private const SIGNATURE = 'signature';
    private const HASH = 'hash';

    public function __construct(private Switches $switches, private string $key = self::KEY)
    {
    }

    public function bot(): ?string
    {
        $app = $this->switches->first(TelegramApp::class);

        return null === $app ? null : $app[1]->get(TelegramApp::BOT);
    }

    public function launch(string $raw): ?Launch
    {
        $bot = $this->bot();
        $fields = self::fields($raw);
        if (null === $bot || '' === $bot || !$this->signed($bot, $fields)) {
            return null;
        }

        $decoded = json_decode($fields['user'] ?? '', true);
        $user = new Answer(\is_array($decoded) ? $decoded : []);
        $id = $user->text('id');
        if (null === $id) {
            return null;
        }

        $username = $user->text('username');
        [$first, $last] = [$user->text('first_name'), $user->text('last_name')];

        $launch = new Launch(
            new Profile(
                $id,
                firstName: $first,
                lastName: $last,
                account: null === $username ? trim($first.' '.$last) : '@'.$username,
                picture: $user->text('photo_url'),
            ),
            null !== $user->text('allows_write_to_pm') || !$this->notifies($bot),
            (int) ($fields['auth_date'] ?? ''),
            $fields['start_param'] ?? '',
        );

        return $launch->fresh() ? $launch : null;
    }

    private function notifies(string $bot): bool
    {
        return array_any(
            $this->switches->enabled(BotGateway::class),
            static fn (array $module): bool => TelegramApp::SERVICE === $module[0]->service() && str_starts_with($module[1]->get(BotGateway::TOKEN), $bot.':'),
        );
    }

    /** @param array<string, string> $fields */
    private function signed(string $bot, array $fields): bool
    {
        $signature = base64_decode(strtr($fields[self::SIGNATURE] ?? '', '-_', '+/'), true);
        if (false === $signature || \SODIUM_CRYPTO_SIGN_BYTES !== \strlen($signature)) {
            return false;
        }

        unset($fields[self::SIGNATURE], $fields[self::HASH]);
        ksort($fields, \SORT_STRING);
        $lines = [$bot.':'.self::SUBJECT];
        foreach ($fields as $name => $value) {
            $lines[] = $name.'='.$value;
        }

        $key = sodium_hex2bin($this->key);

        return '' !== $key && sodium_crypto_sign_verify_detached($signature, implode("\n", $lines), $key);
    }

    /** @return array<string, string> */
    private static function fields(string $raw): array
    {
        $fields = [];
        foreach (explode('&', $raw) as $pair) {
            [$name, $value] = explode('=', $pair, 2) + [1 => ''];
            $fields[urldecode($name)] = urldecode($value);
        }

        return $fields;
    }
}

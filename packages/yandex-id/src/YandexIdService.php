<?php

declare(strict_types=1);

namespace AdzerCMS\YandexId;

use AdzerCMS\Contracts\Login\Authorization;
use AdzerCMS\Contracts\Login\Callback;
use AdzerCMS\Contracts\Login\Client;
use AdzerCMS\Contracts\Login\Exchange;
use AdzerCMS\Contracts\Login\LoginService;
use AdzerCMS\Contracts\Login\Profile;
use AdzerCMS\Contracts\Login\Redirects;
use AdzerCMS\Contracts\Module\Credentials;
use AdzerCMS\Contracts\Setting\Guided;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

final class YandexIdService implements LoginService, Guided
{
    public const AUTHORIZE = 'https://oauth.yandex.ru/authorize';
    public const TOKEN = 'https://oauth.yandex.ru/token';
    public const USER_INFO = 'https://login.yandex.ru/info?format=json';
    public const AVATAR = 'https://avatars.yandex.net/get-yapic/%s/islands-200';

    private const SCOPE = 'login:info login:email login:default_phone login:avatar';
    private const MAIL_DOMAINS = ['yandex.ru', 'ya.ru', 'yandex.com', 'yandex.by', 'yandex.kz'];

    public function __construct(
        private readonly Redirects $redirects,
    ) {
    }

    public function name(): TranslatableInterface
    {
        return t('yandexid.name');
    }

    public function color(): string
    {
        return '#fc3f1d';
    }

    public function credentials(): array
    {
        return [Client::Id->field(), Client::Secret->field()];
    }

    public function guide(): array
    {
        return [
            t('yandexid.guide.account'),
            t('yandexid.guide.app'),
            t('yandexid.guide.redirect', ['url' => $this->redirects->uri($this)]),
            t('yandexid.guide.access'),
            t('yandexid.guide.client'),
        ];
    }

    public function authorization(Credentials $credentials): Authorization
    {
        return new Authorization(self::AUTHORIZE, $credentials->get(Client::Id->value), self::SCOPE);
    }

    public function profile(Credentials $credentials, Callback $callback, Exchange $exchange): Profile
    {
        $token = $exchange->post(
            self::TOKEN,
            ['grant_type' => 'authorization_code', 'code' => $callback->code, 'code_verifier' => $callback->secret],
            Client::basic($credentials),
        );
        $user = $exchange->get(self::USER_INFO, ['Authorization' => 'OAuth '.$token->text('access_token')]);
        $email = $user->text('default_email');
        $login = $user->text('login');
        $avatar = null === $user->text('is_avatar_empty') ? $user->text('default_avatar_id') : null;

        return new Profile(
            $user->text('id') ?? '',
            phone: $user->text('default_phone', 'number'),
            email: $email,
            firstName: $user->text('first_name'),
            lastName: $user->text('last_name'),
            account: $login,
            phoneVerified: true,
            emailVerified: null !== $email && null !== $login && self::mailbox($email, $login),
            picture: null === $avatar ? null : \sprintf(self::AVATAR, $avatar),
        );
    }

    private static function mailbox(string $email, string $login): bool
    {
        [$local, $domain] = explode('@', strtolower($email), 2) + ['', ''];

        return \in_array($domain, self::MAIL_DOMAINS, true) && strtr($local, '.', '-') === strtr(strtolower($login), '.', '-');
    }
}

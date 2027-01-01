<?php

declare(strict_types=1);

namespace AdzerCMS\SmartCaptcha;

use AdzerCMS\Contracts\Captcha\CaptchaService;
use AdzerCMS\Contracts\Captcha\Key;
use AdzerCMS\Contracts\Captcha\Size;
use AdzerCMS\Contracts\Setting\Guided;

use function Symfony\Component\Translation\t;

final readonly class SmartCaptchaService implements CaptchaService, Guided
{
    private const FORBIDDEN = 403;

    public function credentials(): array
    {
        return [Key::Site->field(), Key::Secret->field()];
    }

    public function guide(): array
    {
        return [t('smartcaptcha.guide.create'), t('smartcaptcha.guide.keys'), t('smartcaptcha.guide.payment')];
    }

    public function script(string $onload): string
    {
        return 'https://smartcaptcha.yandexcloud.net/captcha.js?render=onload&onload='.$onload;
    }

    public function origins(): array
    {
        return ['https://smartcaptcha.yandexcloud.net'];
    }

    public function verifier(): string
    {
        return 'https://smartcaptcha.yandexcloud.net/validate';
    }

    public function api(): string
    {
        return 'smartCaptcha';
    }

    public function sizes(): array
    {
        return [new Size(280, 120), new Size(240, 140), new Size(200, 156)];
    }

    public function field(): string
    {
        return 'smart-token';
    }

    public function payload(string $token, string $ip): array
    {
        return ['token' => $token, 'ip' => $ip];
    }

    public function accepted(array $answer): bool
    {
        return 'ok' === ($answer['status'] ?? null);
    }

    public function secretRefused(int $status, array $answer): bool
    {
        return self::FORBIDDEN === $status;
    }
}

<?php

declare(strict_types=1);

namespace AdzerCMS\HCaptcha;

use AdzerCMS\Contracts\Captcha\CaptchaService;
use AdzerCMS\Contracts\Captcha\Key;
use AdzerCMS\Contracts\Captcha\Size;
use AdzerCMS\Contracts\Setting\Guided;

use function Symfony\Component\Translation\t;

final readonly class HCaptchaService implements CaptchaService, Guided
{
    private const SECRET = 'invalid-input-secret';

    public function credentials(): array
    {
        return [Key::Site->field(), Key::Secret->field()];
    }

    public function guide(): array
    {
        return [t('hcaptcha.guide.site'), t('hcaptcha.guide.secret'), t('hcaptcha.guide.shared')];
    }

    public function script(string $onload): string
    {
        return 'https://js.hcaptcha.com/1/api.js?render=explicit&onload='.$onload;
    }

    public function origins(): array
    {
        return ['https://hcaptcha.com', 'https://*.hcaptcha.com'];
    }

    public function verifier(): string
    {
        return 'https://api.hcaptcha.com/siteverify';
    }

    public function api(): string
    {
        return 'hcaptcha';
    }

    public function sizes(): array
    {
        return [new Size(302, 76, 'normal'), new Size(158, 138, 'compact')];
    }

    public function field(): string
    {
        return 'h-captcha-response';
    }

    public function payload(string $token, string $ip): array
    {
        return ['response' => $token, 'remoteip' => $ip];
    }

    public function accepted(array $answer): bool
    {
        return true === ($answer['success'] ?? null);
    }

    public function secretRefused(int $status, array $answer): ?bool
    {
        return \in_array(self::SECRET, (array) ($answer['error-codes'] ?? []), true) ? true : null;
    }
}

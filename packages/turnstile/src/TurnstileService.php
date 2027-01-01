<?php

declare(strict_types=1);

namespace AdzerCMS\Turnstile;

use AdzerCMS\Contracts\Captcha\CaptchaService;
use AdzerCMS\Contracts\Captcha\Key;
use AdzerCMS\Contracts\Captcha\Size;
use AdzerCMS\Contracts\Setting\Guided;

use function Symfony\Component\Translation\t;

final readonly class TurnstileService implements CaptchaService, Guided
{
    private const SECRET = 'invalid-input-secret';
    private const RESPONSE = 'invalid-input-response';

    public function credentials(): array
    {
        return [Key::Site->field(), Key::Secret->field()];
    }

    public function guide(): array
    {
        return [t('turnstile.guide.widget'), t('turnstile.guide.form'), t('turnstile.guide.keys')];
    }

    public function script(string $onload): string
    {
        return 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit&onload='.$onload;
    }

    public function origins(): array
    {
        return ['https://challenges.cloudflare.com'];
    }

    public function verifier(): string
    {
        return 'https://challenges.cloudflare.com/turnstile/v0/siteverify';
    }

    public function api(): string
    {
        return 'turnstile';
    }

    public function sizes(): array
    {
        return [new Size(300, 65, 'normal'), new Size(150, 140, 'compact')];
    }

    public function field(): string
    {
        return 'cf-turnstile-response';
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
        $codes = (array) ($answer['error-codes'] ?? []);

        return match (true) {
            \in_array(self::SECRET, $codes, true) => true,
            \in_array(self::RESPONSE, $codes, true) => false,
            default => null,
        };
    }
}

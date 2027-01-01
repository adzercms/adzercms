<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Captcha\Fixture\Ward;

use AdzerCMS\Contracts\Captcha\CaptchaService;
use AdzerCMS\Contracts\Captcha\Key;
use AdzerCMS\Contracts\Captcha\Size;
use AdzerCMS\Core\Module\Switches;

final class WardCaptcha implements CaptchaService
{
    public const SETTINGS = 'captcha.ward.';
    public const ORIGIN = 'https://ward.test';
    public const FIELD = 'ward-token';
    public const SITE = 'ward-site';
    public const REFUSED = 'bad-secret';
    public const HEIGHT = 90;

    /** @return array<string, string> */
    public static function enabled(): array
    {
        return [self::SETTINGS.Switches::ENABLED => '1', self::SETTINGS.Key::Site->value => self::SITE, self::SETTINGS.Key::Secret->value => 'ward-secret'];
    }

    public function credentials(): array
    {
        return [Key::Site->field(), Key::Secret->field()];
    }

    public function script(string $onload): string
    {
        return self::ORIGIN.'/api.js?onload='.$onload;
    }

    public function api(): string
    {
        return 'ward';
    }

    public function sizes(): array
    {
        return [new Size(300, self::HEIGHT)];
    }

    public function origins(): array
    {
        return [self::ORIGIN];
    }

    public function verifier(): string
    {
        return self::ORIGIN.'/verify';
    }

    public function field(): string
    {
        return self::FIELD;
    }

    public function payload(string $token, string $ip): array
    {
        return ['response' => $token];
    }

    public function accepted(array $answer): bool
    {
        return true === ($answer['success'] ?? null);
    }

    public function secretRefused(int $status, array $answer): bool
    {
        return \in_array(self::REFUSED, (array) ($answer['error-codes'] ?? []), true);
    }
}

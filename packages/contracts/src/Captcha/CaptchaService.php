<?php

declare(strict_types=1);

namespace AdzerCMS\Contracts\Captcha;

use AdzerCMS\Contracts\Module\Switchable;

interface CaptchaService extends Switchable
{
    public function script(string $onload): string;

    public function api(): string;

    // ACMS-UI-0302
    public function height(): int;

    /** @return list<string> */
    public function origins(): array;

    public function verifier(): string;

    public function field(): string;

    /** @return array<string, string> */
    public function payload(string $token, string $ip): array;

    /** @param array<mixed> $answer */
    public function accepted(array $answer): bool;

    /** @param array<mixed> $answer */
    public function secretRefused(int $status, array $answer): ?bool;
}

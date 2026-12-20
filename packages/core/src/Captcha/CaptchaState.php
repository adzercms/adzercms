<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Captcha;

use AdzerCMS\Contracts\Captcha\CaptchaService;
use AdzerCMS\Contracts\Ui\Fragment;
use AdzerCMS\Core\Module\Switches;

final readonly class CaptchaState implements Fragment
{
    private const TEMPLATE = '@Admin/admin/_captcha_state.html.twig';

    public function __construct(private Switches $switches, private Captcha $captcha)
    {
    }

    public function place(): string
    {
        $active = $this->switches->first(CaptchaService::class);

        return null === $active ? '' : Fragment::ADMIN_SETTINGS_MODULE.$this->switches->key($active[0]);
    }

    public function fragment(?int $subject): array
    {
        return ['template' => self::TEMPLATE, 'context' => ['probe' => $this->captcha->probe()?->badge(), 'captcha' => $this->captcha->widget()]];
    }
}

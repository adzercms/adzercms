<?php

declare(strict_types=1);

namespace AdzerCMS\Contracts\Login;

use AdzerCMS\Contracts\Module\Switchable;
use Symfony\Contracts\Translation\TranslatableInterface;

interface MiniApp extends Switchable
{
    public function service(): string;

    public function name(): TranslatableInterface;
}

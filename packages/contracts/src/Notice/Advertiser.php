<?php

declare(strict_types=1);

namespace AdzerCMS\Contracts\Notice;

use Symfony\Contracts\Translation\TranslatableInterface;

interface Advertiser
{
    public function advertises(): ?TranslatableInterface;
}

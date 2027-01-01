<?php

declare(strict_types=1);

namespace AdzerCMS\Contracts\Captcha;

final readonly class Size
{
    public function __construct(public int $width, public int $height, public ?string $name = null)
    {
    }
}

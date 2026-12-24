<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Listing;

final readonly class Model3d
{
    public function __construct(public string $url, public int $roll = 0, public int $pitch = 0, public int $yaw = 0)
    {
    }
}

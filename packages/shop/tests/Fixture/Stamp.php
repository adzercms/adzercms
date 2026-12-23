<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Tests\Fixture;

use AdzerCMS\Shop\Photo\PhotoDisplay;

final class Stamp implements PhotoDisplay
{
    public const SENIOR = 'shop.stamp.senior';
    public const JUNIOR = 'shop.stamp.junior';

    public ?string $version = null;

    public function version(): ?string
    {
        return $this->version;
    }

    public function path(string $original): string
    {
        $path = $original.'.'.$this->version;
        file_put_contents($path, $this->version);

        return $path;
    }
}

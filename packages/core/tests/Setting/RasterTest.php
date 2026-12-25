<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Setting;

use AdzerCMS\Core\Setting\Raster;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RasterTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function vectors(): iterable
    {
        yield 'size of its own' => ['<svg xmlns="http://www.w3.org/2000/svg" width="1000" height="500"><rect width="1000" height="500"/></svg>'];
        yield 'view box only' => ['<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 300 150"><rect width="300" height="150"/></svg>'];
        yield 'a smaller svg inside' => ['<svg xmlns="http://www.w3.org/2000/svg" width="1000" height="500"><svg width="25" height="25" viewBox="0 0 25 25"><rect width="25" height="25"/></svg></svg>'];
    }

    #[DataProvider('vectors')]
    public function testSvgIsDrawnAtTheAskedSize(string $source): void
    {
        $path = sys_get_temp_dir().'/raster-'.bin2hex(random_bytes(8)).'.svg';
        file_put_contents($path, $source);

        try {
            $picture = Raster::of($path, 512, 512);
        } finally {
            unlink($path);
        }

        self::assertSame([512, 256], [$picture->getImageWidth(), $picture->getImageHeight()]);
    }
}

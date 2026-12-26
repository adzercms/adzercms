<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Build;

use AdzerCMS\Core\Setting\Secrets;
use Symfony\Component\Filesystem\Filesystem;

final readonly class Preview
{
    public const COOKIE = 'adzercms_preview';
    public const TERM = 86400;

    public function __construct(private string $file)
    {
    }

    public function keep(string $theme): void
    {
        KeptSelection::ofEnvironment($theme)->write($this->file);
    }

    public function drop(): void
    {
        (new Filesystem())->remove($this->file);
    }

    public function read(): ?KeptSelection
    {
        return KeptSelection::read($this->file);
    }

    public static function mark(string $theme, int $until, string $secret): string
    {
        return $theme.'.'.$until.'.'.Secrets::signature(self::COOKIE.'.'.$theme.'.'.$until, $secret);
    }

    public static function marked(string $mark, int $now, string $secret): ?string
    {
        [$theme, $until] = explode('.', $mark, 3) + ['', ''];

        return '' !== $secret && ctype_digit($until) && (int) $until > $now && hash_equals(self::mark($theme, (int) $until, $secret), $mark) ? $theme : null;
    }
}

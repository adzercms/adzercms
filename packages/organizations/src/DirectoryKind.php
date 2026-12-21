<?php

declare(strict_types=1);

namespace AdzerCMS\Organizations;

use AdzerCMS\Contracts\Module\Kind;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

enum DirectoryKind: string implements Kind
{
    case Directory = 'DIRECTORY_MODULES';

    public function key(): string
    {
        return 'directory';
    }

    public function label(): TranslatableInterface
    {
        return t('organizations.kind');
    }

    public function environment(): string
    {
        return $this->value;
    }

    public function single(): bool
    {
        return false;
    }
}

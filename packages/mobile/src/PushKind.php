<?php

declare(strict_types=1);

namespace AdzerCMS\Mobile;

use AdzerCMS\Contracts\Module\Kind;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

enum PushKind: string implements Kind
{
    case Delivery = 'PUSH_MODULE';

    public function key(): string
    {
        return 'push';
    }

    public function label(): TranslatableInterface
    {
        return t('mobile.kind');
    }

    public function environment(): string
    {
        return $this->value;
    }

    public function single(): bool
    {
        return true;
    }
}

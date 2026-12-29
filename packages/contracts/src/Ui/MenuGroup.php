<?php

declare(strict_types=1);

namespace AdzerCMS\Contracts\Ui;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

// ACMS-UI-0253
enum MenuGroup: string implements TranslatableInterface
{
    case Clients = 'clients';
    case Services = 'services';
    case Shop = 'shop';
    case Money = 'money';
    case Servers = 'servers';
    case Site = 'site';
    case System = 'system';

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans('core.menu.'.$this->value, locale: $locale);
    }

    /** @return int zero — the group goes by the weight of its items */
    public static function order(?TranslatableInterface $group): int
    {
        return $group instanceof self ? (int) array_search($group, self::cases(), true) + 1 : 0;
    }
}

<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Ui;

use AdzerCMS\Contracts\Ui\Area;
use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Site\Hosts;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Twig\Attribute\AsTwigFunction;

final readonly class Frame
{
    public function __construct(
        private Menus $menus,
        private Entries $entries,
        private RequestStack $requests,
        private AuthorizationCheckerInterface $authorization,
    ) {
    }

    #[AsTwigFunction('admin_page')]
    public function administers(): bool
    {
        return $this->authorization->isGranted(Role::ADMIN)
            && (Hosts::ADMIN === $this->requests->getMainRequest()?->attributes->get(Hosts::ROLE)
                || array_any(array_merge(...array_column($this->menus->of(Area::Admin->value), 'items')), static fn (array $entry): bool => $entry['active']));
    }

    #[AsTwigFunction('cabinet_on_site')]
    public function onSite(): bool
    {
        return $this->authorization->isGranted(Role::USER) && $this->entries->shared() && !$this->administers();
    }
}

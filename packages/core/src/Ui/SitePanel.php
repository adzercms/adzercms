<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Ui;

use AdzerCMS\Contracts\Ui\Area;
use AdzerCMS\Contracts\Ui\MenuItem;
use AdzerCMS\Contracts\Ui\PageEditor;
use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Site\Hosts;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Twig\Attribute\AsTwigFunction;

final readonly class SitePanel
{
    public const COOKIE = 'site_panel';
    public const HIDDEN = 'hidden';

    /** @param iterable<PageEditor> $editors */
    public function __construct(
        #[AutowireIterator(PageEditor::class)]
        private iterable $editors,
        private Menus $menus,
        private RequestStack $requests,
        private AuthorizationCheckerInterface $authorization,
    ) {
    }

    /** @return array{edit: ?string, sections: list<MenuItem>, hidden: bool}|null */
    #[AsTwigFunction('site_panel')]
    public function shown(): ?array
    {
        $request = $this->requests->getMainRequest();
        if (Hosts::SITE !== $request?->attributes->get(Hosts::ROLE) || !$this->authorization->isGranted(Role::ADMIN)) {
            return null;
        }
        $items = array_column(array_merge(...array_column($this->menus->of(Area::Admin->value), 'items')), 'item');

        return [
            'edit' => $request === $this->requests->getCurrentRequest() ? $this->editor($request) : null,
            'sections' => array_values(array_filter($items, static fn (MenuItem $item): bool => !$item->dialog)),
            'hidden' => self::HIDDEN === $request->cookies->get(self::COOKIE),
        ];
    }

    private function editor(Request $request): ?string
    {
        $route = (string) $request->attributes->get('_route');
        $parameters = array_filter((array) $request->attributes->get('_route_params'), is_string(...));
        foreach ($this->editors as $editor) {
            $address = $editor->address($route, $parameters);
            if (null !== $address) {
                return $address;
            }
        }

        return null;
    }
}

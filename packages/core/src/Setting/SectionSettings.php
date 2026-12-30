<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Setting;

use AdzerCMS\Contracts\Ui\AdminEntry;
use AdzerCMS\Contracts\Ui\Area;
use AdzerCMS\Core\Module\Bundles;
use AdzerCMS\Core\Module\Registry;
use AdzerCMS\Core\Ui\Entries;
use AdzerCMS\Core\Ui\Menus;
use AdzerCMS\Core\Ui\PageTabs;
use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Attribute\AsTwigFunction;

// ACMS-CORE-1384
final readonly class SectionSettings
{
    public function __construct(
        private Menus $menus,
        private Catalog $catalog,
        private Bundles $bundles,
        private Entries $entries,
        private RequestStack $requests,
    ) {
    }

    #[AsTwigFunction('section_settings')]
    public function url(): ?string
    {
        $asked = $this->requests->getMainRequest()?->attributes;
        $route = $asked?->getString('_route');
        $modules = $this->catalog->modules();
        $own = $this->module(strstr((string) $asked?->getString('_controller'), '::', true) ?: '');

        if (!isset($modules[$own]) || !array_any($this->menus->pages(Area::Admin), static fn (array $entry): bool => $entry['active'] && $route === $entry['item']->route)) {
            return null;
        }

        ['screen' => $screen, 'owner' => $owner] = $asked?->get(PageTabs::class) ?? ['screen' => $route, 'owner' => null];
        foreach ($modules as $key => $fields) {
            foreach ($fields as $field) {
                if (\in_array($screen, $field->section->screens ?? [], true)) {
                    return $this->entries->url(AdminEntry::ModuleSettings, ['key' => $key, 'page' => $field->section?->key]);
                }
            }
        }
        $module = \is_object($owner) ? $this->module($owner::class) : $own;

        return isset($modules[$module]) ? $this->entries->url(AdminEntry::ModuleSettings, ['key' => $module]) : null;
    }

    private function module(string $class): string
    {
        $bundle = $this->bundles->of($class);

        return null === $bundle ? '' : Registry::lowerKey($bundle);
    }
}

<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Site;

use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Contracts\Setting\Owner;
use AdzerCMS\Contracts\Setting\Page;
use AdzerCMS\Contracts\Setting\Type;
use AdzerCMS\Core\Seo\PageMap;
use AdzerCMS\Core\Setting\Settings;
use Symfony\Component\DependencyInjection\Attribute\AutowireServiceClosure;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

final readonly class Home implements Owner
{
    public const NAME = 'site.home';
    public const PARAMETER = '_home';
    public const PATH = '/';

    /**
     * @param \Closure(): Settings $settings
     * @param \Closure(): PageMap  $pages
     */
    public function __construct(
        #[AutowireServiceClosure(Settings::class)]
        private \Closure $settings,
        #[AutowireServiceClosure(PageMap::class)]
        private \Closure $pages,
    ) {
    }

    public function settingFields(): array
    {
        return [new Field(self::NAME, t('core.setting.home'), Type::Choice, choices: $this->choices(...), page: Page::General)];
    }

    public function route(): ?string
    {
        $route = ($this->settings)()->get(self::NAME);

        return \in_array($route, ['', self::PATH], true) ? null : $route;
    }

    /** @return array<string, TranslatableInterface> */
    private function choices(): array
    {
        $pages = ($this->pages)()->single();

        return [self::PATH => t('core.setting.home_path'), ...array_combine(array_column($pages, 'route'), array_column($pages, 'label'))];
    }
}

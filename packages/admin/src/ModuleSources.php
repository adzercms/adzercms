<?php

declare(strict_types=1);

namespace AdzerCMS\Admin;

use AdzerCMS\Contracts\Setting\Page;
use AdzerCMS\Contracts\Ui\Badge;
use AdzerCMS\Contracts\Ui\Fragment;
use AdzerCMS\Core\Composer\Artifacts;
use AdzerCMS\Core\Module\Catalog;
use AdzerCMS\Core\Module\Opotopo;
use AdzerCMS\Core\Module\Sources;
use AdzerCMS\Core\Module\Store;
use AdzerCMS\Core\Ui\Column;
use AdzerCMS\Core\Ui\Table;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

use function Symfony\Component\Translation\t;

/**
 * @phpstan-type Action array{label: string, href: string}|array{label: string, route: string, params: array<string, int>, post?: true, confirm?: string}
 * @phpstan-type Origin array{source: string, down: ?Badge, access: bool, actions: list<Action>, drop: ?string, hidden: array<string, string>}
 */
final readonly class ModuleSources implements Fragment
{
    public const PAGE = Page::Extensions;

    public function __construct(
        private RequestStack $requests,
        private Catalog $catalog,
        private Sources $sources,
        private Artifacts $artifacts,
        private Store $store,
        private Opotopo $opotopo,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function place(): string
    {
        return self::ADMIN_SETTINGS.self::PAGE->value;
    }

    public function fragment(?int $subject): array
    {
        $table = Table::of($this->requests->getCurrentRequest() ?? throw new \LogicException('module sources render within a request'), 'admin_settings', [
            Column::live('source', t('admin.sources.source'), static fn (array $row): string => $row['source']),
            Column::live('access', t('admin.sources.access'), static fn (array $row): bool => $row['access']),
            Column::plain('actions'),
        ], 'source', sticky: ['page' => self::PAGE->value], live: true, id: 'sources', creation: [['route' => 'admin_source_new', 'params' => [], 'label' => t('admin.sources.add')], ['route' => 'admin_source_zip', 'params' => [], 'label' => t('admin.sources.upload')]]);
        [$base, $own] = $this->origins($this->catalog->rows()['down']);

        return ['template' => '@Admin/admin/_sources.html.twig', 'context' => ['table' => $table, 'rows' => $table->rows($own, $base)]];
    }

    /**
     * @param list<string> $down
     *
     * @return array{list<Origin>, list<Origin>}
     */
    private function origins(array $down): array
    {
        $connected = $this->opotopo->connected();
        $base = array_map(fn (string $url): array => Opotopo::COLLECTION === $url
            ? self::origin($url, \in_array($url, $down, true), $connected, [$connected
                ? ['label' => 'core.action.disconnect', 'route' => 'admin_opotopo_disconnect', 'params' => [], 'post' => true, 'confirm' => 'admin.opotopo.disconnect_confirm']
                : ['label' => 'core.action.connect', 'href' => $this->urls->generate('admin_opotopo_connect')]])
            : self::origin($url, \in_array($url, $down, true)), [$this->store->url(), ...Sources::BASE]);
        $own = [];
        foreach ($this->artifacts->archives() as $archive) {
            $own[] = self::origin($archive['name'].' '.$archive['version'], drop: $this->urls->generate('admin_source_zip_drop'), hidden: ['package' => $archive['name'], 'version' => $archive['normalized']]);
        }
        foreach ($this->sources->own() as $source) {
            $own[] = self::origin(
                $source->getUrl(),
                \in_array($source->getUrl(), $down, true),
                null !== $source->getTokenCipher(),
                [['label' => 'admin.setting.credentials', 'route' => 'admin_source_credentials', 'params' => ['id' => (int) $source->getId()]]],
                $this->urls->generate('admin_source_drop', ['id' => $source->getId()]),
            );
        }

        return [$base, $own];
    }

    /**
     * @param list<Action>          $actions
     * @param array<string, string> $hidden
     *
     * @return Origin
     */
    private static function origin(string $source, bool $down = false, bool $access = false, array $actions = [], ?string $drop = null, array $hidden = []): array
    {
        return [
            'source' => $source,
            'down' => $down ? Badge::bad(t('admin.sources.down')) : null,
            'access' => $access,
            'actions' => $actions,
            'drop' => $drop,
            'hidden' => $hidden,
        ];
    }
}

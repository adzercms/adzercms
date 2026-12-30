<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Ui;

use AdzerCMS\Contracts\Ui\Tab;
use AdzerCMS\Contracts\Ui\Tabs;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\HttpFoundation\Request;

final readonly class PageTabs
{
    /** @param iterable<Tabs> $owners */
    public function __construct(
        #[AutowireIterator(Tabs::class)]
        private iterable $owners,
    ) {
    }

    /** @return array<string, array{tab: Tab, owner: Tabs}> */
    public function of(string $page, ?int $subject): array
    {
        $found = [];
        foreach ($this->owners as $owner) {
            if ($owner->page() !== $page) {
                continue;
            }
            foreach ($owner->tabs($subject) as $tab) {
                if (isset($found[$tab->key])) {
                    throw new \LogicException(\sprintf('tab %s of page %s is declared twice', $tab->key, $page));
                }
                $found[$tab->key] = ['tab' => $tab, 'owner' => $owner];
            }
        }
        uasort($found, static fn (array $left, array $right): int => $left['tab']->weight <=> $right['tab']->weight);

        return $found;
    }

    // ACMS-CORE-1380
    /** @return list<string> */
    public function routes(string $page): array
    {
        return array_merge(...array_values(array_map(static fn (array $entry): array => $entry['tab']->routes, $this->of($page, null))));
    }

    // ACMS-CORE-0022
    /**
     * @return array{
     *     tabs: array<string, array{tab: Tab, owner: Tabs}>,
     *     tab: string,
     *     fragment: array{template: string, context: array<string, mixed>, actions: list<array<string, mixed>>},
     * }|null
     */
    public function opened(string $page, ?int $subject, Request $request): ?array
    {
        $tabs = $this->of($page, $subject);
        $asked = $request->query->getString('tab');
        $tab = isset($tabs[$asked]) ? $asked : (string) array_key_first($tabs);
        $fragment = $this->render($tabs, $tab, $subject, $request, ['tab' => $tab]);
        if (null === $fragment) {
            return null;
        }
        // ACMS-CORE-1384
        $request->attributes->set(self::class, ['screen' => $page.'/'.$tab, 'owner' => $tabs[$tab]['tab']->owner ?? $tabs[$tab]['owner']]);

        return ['tabs' => $tabs, 'tab' => $tab, 'fragment' => $fragment];
    }

    // ACMS-UI-0263
    /**
     * @param array<string, array{tab: Tab, owner: Tabs}> $tabs
     * @param array<string, mixed>                        $sticky
     *
     * @return array{template: string, context: array<string, mixed>, actions: list<array<string, mixed>>}|null
     */
    public function render(array $tabs, string $key, ?int $subject, Request $request, array $sticky): ?array
    {
        if (!isset($tabs[$key])) {
            return null;
        }
        $fragment = $tabs[$key]['owner']->tab($key, $subject, $request, $sticky);
        $table = $fragment['context']['table'] ?? null;

        return ['actions' => [...$table instanceof Table ? $table->creation : [], ...$fragment['actions'] ?? []]] + $fragment;
    }
}

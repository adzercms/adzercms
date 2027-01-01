<?php

declare(strict_types=1);

namespace AdzerCMS\Admin;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Contracts\Ui\Area;
use AdzerCMS\Contracts\Ui\MenuItem;
use AdzerCMS\Core\Setting\Language;
use AdzerCMS\Core\Setting\Settings;
use AdzerCMS\Core\Ui\GuardedSave;
use AdzerCMS\Core\Ui\Menus;
use AdzerCMS\Core\Ui\Stored;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * @phpstan-import-type Text from TextForm
 */
final readonly class MenuEditor
{
    public const ICON = 'icon';
    public const NAME = 'name';
    private const DOMAIN = 'messages';

    public function __construct(
        private Menus $menus,
        private Settings $settings,
        private GuardedSave $saves,
        private TextForm $texts,
        private Language $language,
    ) {
    }

    public function item(Area $area, string $route): ?MenuItem
    {
        $entries = array_merge(...array_column($this->menus->whole($area), 'items'));

        return array_find(array_column($entries, 'item'), static fn (MenuItem $item): bool => $route === $item->route);
    }

    public function icon(MenuItem $item): string
    {
        return $this->settings->get(Menus::icon($item)->name);
    }

    public function opened(MenuItem $item): Stored
    {
        return new Stored(Menus::icon($item)->name, [$this->icon($item)]);
    }

    /** @return array<string, array{language: TranslatableInterface, text: Text}> */
    public function names(MenuItem $item): array
    {
        $label = $item->label;
        if (!$label instanceof TranslatableMessage) {
            return [];
        }

        $names = [];
        foreach ($this->language->choices() as $locale => $language) {
            $text = $this->texts->text($locale, $label->getDomain() ?? self::DOMAIN, $label->getMessage());
            if (null !== $text) {
                $names[$locale] = ['language' => $language, 'text' => $text];
            }
        }

        return $names;
    }

    /**
     * @param array<array-key, mixed> $names
     *
     * @return array<string, Refusal> by the fields of the form
     */
    public function save(MenuItem $item, string $icon, array $names): array
    {
        $field = Menus::icon($item);
        $refusals = [self::ICON => $this->saves->named($field->name, function () use ($item): Stored {
            $this->settings->reset();

            return $this->opened($item);
        }, fn (): ?Refusal => $this->settings->save($field, $icon))];

        foreach (array_keys($this->names($item)) as $locale) {
            $name = $names[$locale] ?? null;
            if (\is_string($name) && $item->label instanceof TranslatableMessage) {
                $refusals[self::NAME.'.'.$locale] = $this->texts->save($locale, $item->label->getDomain() ?? self::DOMAIN, $item->label->getMessage(), $name);
            }
        }

        return array_filter($refusals);
    }
}

<?php

declare(strict_types=1);

namespace AdzerCMS\Admin;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Text\Texts;
use AdzerCMS\Core\Ui\Stored;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

/**
 * @phpstan-type Text array{place: array{label?: TranslatableInterface, route?: string, parameters?: array<string, string|int>}, source: string, stored: ?string, opened: Stored}
 */
final readonly class TextForm
{
    public function __construct(
        private Texts $texts,
        private TranslationEditor $editor,
    ) {
    }

    /** @return Text|null */
    public function text(string $locale, string $domain, string $message): ?array
    {
        $catalogue = $this->texts->catalogue($locale);
        if (!$catalogue->defines($message, $domain)) {
            return null;
        }

        $source = $catalogue->get($message, $domain);
        $opened = $this->texts->shown($locale, $domain, $message);
        $value = $opened->values[0] ?? null;
        $stored = \is_string($value) ? $value : null;
        $place = $this->editor->select($domain, $message, $source, $stored);

        return null === $place ? null : ['place' => $place, 'source' => $source, 'stored' => $stored, 'opened' => $opened];
    }

    public function save(string $locale, string $domain, string $message, string $value): ?Refusal
    {
        return $this->editor->accepts($value) ? $this->texts->save($locale, $domain, $message, $value) : new Refusal(t('admin.translation.plain'));
    }
}

<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Form;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Setting\Language;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

final readonly class ProductTexts
{
    /** @param iterable<TextComposer> $composers */
    public function __construct(
        #[AutowireIterator(TextComposer::class)]
        private iterable $composers,
        private Language $language,
    ) {
    }

    public function composer(): ?TextComposer
    {
        foreach ($this->composers as $composer) {
            return $composer;
        }

        return null;
    }

    public function compose(TextComposer $composer, ProductForm $form, ProductText $text, ?string $language): string|Refusal
    {
        return $this->language->within(
            null === $language ? null : $this->language->zones()[$language],
            static fn (): string|Refusal => $composer->compose($form, $text),
        );
    }
}

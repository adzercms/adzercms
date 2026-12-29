<?php

declare(strict_types=1);

namespace AdzerCMS\Contracts\Ui;

final readonly class Cell
{
    /**
     * @param list<self> $more
     * @param ?float     $share of a limit, from zero to one
     * @param list<self> $hint  the lines shown over the text
     * @param ?string    $icon  a glyph of the theme that stands for the text, faint until strong or signed
     */
    public function __construct(
        public string $text,
        public int $sign = 0,
        public bool $strong = false,
        public ?string $note = null,
        public ?string $warning = null,
        public array $more = [],
        public ?float $share = null,
        public array $hint = [],
        public ?string $icon = null,
    ) {
    }
}

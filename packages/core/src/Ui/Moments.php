<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Ui;

use AdzerCMS\Core\Text\ShownTexts;
use Twig\Attribute\AsTwigFilter;

// ACMS-UI-0283
final readonly class Moments
{
    public function __construct(private ShownTexts $texts)
    {
    }

    /**
     * @param list<int> $moments
     *
     * @return list<string>
     */
    #[AsTwigFilter('moments')]
    public function of(array $moments, string $text): array
    {
        $pattern = $this->texts->pattern($text);
        $formatter = new \MessageFormatter($this->texts->getLocale(), $pattern);

        return array_map(
            static fn (int $at): string => $formatter->format(['at' => $at])
                ?: throw new \LogicException(\sprintf('ICU refused the pattern %s of a moment', $pattern)),
            $moments,
        );
    }
}

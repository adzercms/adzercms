<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Ui;

use AdzerCMS\Core\Text\ShownTexts;
use Twig\Attribute\AsTwigFilter;

// ACMS-UI-0283
final class Moments
{
    /** @var array{string, string, list<int>}|null */
    private ?array $series = null;

    /** @var list<string> */
    private array $shown = [];

    public function __construct(private readonly ShownTexts $texts)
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
        $series = [$this->texts->getLocale(), $pattern, $moments];

        if ($series !== $this->series) {
            $formatter = new \MessageFormatter($series[0], $pattern);
            $this->shown = array_map(
                static fn (int $at): string => $formatter->format(['at' => $at])
                    ?: throw new \LogicException(\sprintf('ICU refused the pattern %s of a moment', $pattern)),
                $moments,
            );
            $this->series = $series;
        }

        return $this->shown;
    }
}

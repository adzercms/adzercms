<?php

declare(strict_types=1);

namespace AdzerCMS\Theme;

use AdzerCMS\Contracts\Ui\Badged;
use AdzerCMS\Contracts\Ui\Cell;
use AdzerCMS\Core\Ui\Money;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;
use Twig\TwigFunction;

final class ThemeExtension extends AbstractExtension
{
    private const BLANK = '—';
    private const FLAG_ON = '<span class="flag-on">✓</span>';
    private const FLAG_OFF = '<span class="flag-off">✗</span>';
    private const LINK = '~https?://[^\s<>"\'«»]+~iu';
    private const LINK_TAIL = '~[.,;:!?)\]}]+$~u';
    private const TIGHT = 0.9;
    private const JOINT = '~(?<=\w)(?=\.\w)|(?<=\w[@/_])(?=\w)~u';

    /** @var array<string, string> */
    private array $glyphs = [];

    public function __construct(private readonly TranslatorInterface $translator)
    {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('amount', $this->amount(...), ['is_safe' => ['html']]),
            new TwigFunction('badge', $this->badge(...), ['is_safe' => ['html']]),
            new TwigFunction('blank', static fn (): string => self::BLANK),
            new TwigFunction('flag', static fn (bool $on): string => $on ? self::FLAG_ON : self::FLAG_OFF, ['is_safe' => ['html']]),
            new TwigFunction('clip', $this->clip(...), ['is_safe' => ['html']]),
            new TwigFunction('caption', $this->caption(...), ['is_safe' => ['html']]),
            new TwigFunction('line', $this->line(...), ['is_safe' => ['html']]),
            new TwigFunction('cell', $this->cell(...), ['is_safe' => ['html'], 'needs_environment' => true]),
            new TwigFunction('moment', $this->moment(...), ['is_safe' => ['html']]),
            new TwigFunction('hint', $this->hint(...), ['is_safe' => ['html']]),
        ];
    }

    public function getFilters(): array
    {
        return [
            new TwigFilter('links', self::links(...), ['is_safe' => ['html']]),
        ];
    }

    public function hint(string $text): string
    {
        return $this->tip($text, 'tip');
    }

    public function caption(string|TranslatableInterface|null $value): string
    {
        $line = $this->line($value, 'muted');

        return self::BLANK === $line ? '' : $line;
    }

    // ACMS-UI-0306
    public function line(string|TranslatableInterface|null $value, string $extra = ''): string
    {
        $text = $value instanceof TranslatableInterface ? $value->trans($this->translator) : (string) $value;

        return '' === trim($text) ? self::BLANK : sprintf(
            '<span class="%s"><span class="line-text">%s</span></span>',
            rtrim('line '.$extra),
            htmlspecialchars($text, \ENT_QUOTES),
        );
    }

    /** @param string|list<string|TranslatableInterface>|\DateTimeInterface|TranslatableInterface|Cell|null $value */
    public function cell(Environment $twig, string|array|\DateTimeInterface|TranslatableInterface|Cell|null $value): string
    {
        return match (true) {
            $value instanceof Cell => $this->part($twig, $value),
            $value instanceof \DateTimeInterface => $this->moment($value),
            $value instanceof TranslatableInterface => htmlspecialchars($value->trans($this->translator), \ENT_QUOTES),
            null === $value, '' === $value, [] === $value => self::BLANK,
            \is_array($value) => $this->lines($value),
            default => htmlspecialchars($value, \ENT_QUOTES),
        };
    }

    public function moment(?\DateTimeInterface $at): string
    {
        return null === $at ? self::BLANK : $this->lines([
            $this->translator->trans('core.moment.day', ['at' => $at]),
            $this->translator->trans('core.moment.time', ['at' => $at]),
        ]);
    }

    public function clip(string|TranslatableInterface|null $value, ?int $length = null, string $extra = ''): string
    {
        $value = $value instanceof TranslatableInterface ? $value->trans($this->translator) : (string) $value;
        $classes = rtrim('clip '.$extra);

        if ('' === trim($value)) {
            return self::BLANK;
        }

        if (null === $length || mb_strlen($value) <= $length) {
            return sprintf('<span class="%s">%s</span>', $classes, self::breakable($value));
        }

        return sprintf(
            '<span class="%s" title="%s">%s…</span>',
            $classes,
            htmlspecialchars($value, \ENT_QUOTES),
            self::breakable(rtrim(mb_substr($value, 0, $length))),
        );
    }

    // ACMS-UI-0272
    private static function breakable(string $value): string
    {
        return implode('<wbr>', array_map(static fn (string $piece): string => htmlspecialchars($piece, \ENT_QUOTES), preg_split(self::JOINT, $value) ?: [$value]));
    }

    public function amount(string|float|int $value, bool $signed = true, bool $precise = false, string $currency = Money::CURRENCY): string
    {
        $number = (float) $value;
        $class = match (true) {
            !$signed => '',
            $number > 0 => ' class="plus"',
            $number < 0 => ' class="minus"',
            default => '',
        };
        $sum = $precise ? Money::precise($value, $currency) : Money::of($value, $currency);

        return sprintf('<strong%s>%s</strong>', $class, htmlspecialchars($sum->trans($this->translator), \ENT_QUOTES));
    }

    public function badge(Badged $case): string
    {
        return sprintf('<span class="badge badge-%s">%s</span>', $case->badge(), htmlspecialchars($case->label()->trans($this->translator), \ENT_QUOTES));
    }

    public static function links(string $text): string
    {
        $html = '';
        $at = 0;
        preg_match_all(self::LINK, $text, $found, \PREG_OFFSET_CAPTURE);

        foreach ($found[0] as [$url, $offset]) {
            $url = (string) preg_replace(self::LINK_TAIL, '', $url);
            $html .= htmlspecialchars(substr($text, $at, $offset - $at), \ENT_QUOTES).sprintf(
                '<a href="%1$s" target="_blank" rel="noreferrer noopener">%1$s</a>',
                htmlspecialchars($url, \ENT_QUOTES),
            );
            $at = $offset + \strlen($url);
        }

        return $html.htmlspecialchars(substr($text, $at), \ENT_QUOTES);
    }

    // ACMS-UI-0109
    private function part(Environment $twig, Cell $cell): string
    {
        $html = null === $cell->icon ? self::value($cell) : $this->sign($twig, $cell, $cell->icon);

        if (null !== $cell->share) {
            $html .= sprintf('<progress class="limit-bar%s" value="%.3F" aria-hidden="true"></progress>', $cell->share < self::TIGHT ? '' : ' minus', min(1, $cell->share));
        }

        if (null !== $cell->note) {
            $html .= sprintf(' <span class="muted">(%s)</span>', htmlspecialchars($cell->note, \ENT_QUOTES));
        }

        if (null !== $cell->warning && null === $cell->icon) {
            $html .= ' '.$this->tip($cell->warning, 'tip mark');
        }

        foreach ($cell->more as $next) {
            $html .= ' '.$this->part($twig, $next);
        }

        return $html;
    }

    private static function value(Cell $cell): string
    {
        $class = self::tone($cell);
        $text = '' === $cell->text ? self::BLANK : htmlspecialchars($cell->text, \ENT_QUOTES);
        $html = match (true) {
            $cell->strong => sprintf('<strong%s>%s</strong>', '' === $class ? '' : " class=\"$class\"", $text),
            '' !== $class => sprintf('<span class="%s">%s</span>', $class, $text),
            default => $text,
        };

        return [] === $cell->hint ? $html : sprintf('<span>%s%s</span>', $html, self::hinted($cell->hint));
    }

    private function sign(Environment $twig, Cell $cell, string $icon): string
    {
        $tone = null === $cell->warning ? self::tone($cell) : 'warned';
        $lines = [...[] === $cell->hint ? [new Cell($cell->text)] : $cell->hint, ...null === $cell->warning ? [] : [new Cell($cell->warning)]];

        return sprintf(
            '<span class="glyph%s" role="img" aria-label="%s">%s%s</span>',
            match (true) {
                '' !== $tone => ' '.$tone,
                $cell->strong => '',
                default => ' faint',
            },
            htmlspecialchars(implode('. ', array_filter([$cell->text, (string) $cell->warning])), \ENT_QUOTES),
            $this->glyphs[$icon] ??= trim($twig->render('@Theme/_glyph.html.twig', ['name' => $icon])),
            self::hinted($lines),
        );
    }

    private static function tone(Cell $cell): string
    {
        return [-1 => 'minus', 0 => '', 1 => 'plus'][$cell->sign <=> 0];
    }

    /** @param non-empty-list<Cell> $lines */
    private static function hinted(array $lines): string
    {
        return sprintf('<span class="tip-text" popover="manual">%s</span>', implode('<br>', array_map(self::value(...), $lines)));
    }

    private function tip(string $text, string $class): string
    {
        return sprintf(
            '<button type="button" class="%1$s" aria-label="%2$s"><span class="tip-text tip-beside" popover="manual">%2$s</span></button>',
            $class,
            htmlspecialchars($text, \ENT_QUOTES),
        );
    }

    /** @param non-empty-list<string|TranslatableInterface> $lines */
    private function lines(array $lines): string
    {
        $lines = array_map(fn (string|TranslatableInterface $line): string => $line instanceof TranslatableInterface ? $line->trans($this->translator) : $line, $lines);
        $html = htmlspecialchars(array_shift($lines), \ENT_QUOTES);

        foreach ($lines as $line) {
            $html .= "\n".$this->caption($line);
        }

        return $html;
    }
}

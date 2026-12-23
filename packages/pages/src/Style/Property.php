<?php

declare(strict_types=1);

namespace AdzerCMS\Pages\Style;

use AdzerCMS\Contracts\Ui\Titled;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

enum Property: string implements Titled
{
    public const UNITS = ['px', 'rem', 'em', '%', 'vw', 'vh'];
    public const HIDDEN = 'hidden';
    public const SHOWN = 'shown';
    public const STATIC = 'none';
    public const TOP = 'top';
    public const BOTTOM = 'bottom';
    public const FACES = ['--font', '--font-display'];

    private const NUMBER = '\d{1,4}(?:\.\d{1,2})?';
    private const COLOR = '#[0-9a-f]{3,4}|#[0-9a-f]{6}|#[0-9a-f]{8}|rgba?\(\d{1,3}, ?\d{1,3}, ?\d{1,3}(?:, ?(?:0|1|0?\.\d{1,3}))?\)';
    private const FRACTION = '0|1|0?\.\d{1,2}';
    private const ORDER = '\d{1,3}';
    private const PICTURE = '[0-9a-f]{32}\.webp';
    private const TIME = '\d(?:\.\d{1,2})?s';
    private const SECONDS = 's';
    private const ANGLE = '\d{1,3}deg';
    private const DEGREES = 'deg';
    private const SHARE = '%';
    private const PIXELS = 'px';
    private const SPAN = '(?:0|'.self::NUMBER.self::PIXELS.')';
    private const SHADOW = '-?'.self::SPAN.' -?'.self::SPAN.' '.self::SPAN.' -?'.self::SPAN.' (?:'.self::COLOR.'|transparent)';
    private const STOP = '(?:'.self::COLOR.'|transparent)(?: '.self::NUMBER.self::SHARE.')?';
    private const GRADIENTS = [
        'none' => 'none',
        'linear' => 'linear-gradient(var(--gradient-angle),var(--gradient-stops))',
        'radial' => 'radial-gradient(var(--gradient-stops))',
    ];

    case Position = 'position';
    case Left = 'left';
    case Top = 'top';
    case Layer = 'z-index';
    case Rotation = 'rotate';
    case Color = 'color';
    case Background = 'background-color';
    case Gradient = '--gradient';
    case GradientAngle = '--gradient-angle';
    case GradientStops = '--gradient-stops';
    case Picture = 'background-image';
    case Overlay = '--overlay';
    case PictureSize = 'background-size';
    case PicturePosition = 'background-position';
    case PictureRepeat = 'background-repeat';
    case PictureScroll = 'background-attachment';
    case BorderColor = 'border-color';
    case FontFamily = 'font-family';
    case FontSize = 'font-size';
    case FontWeight = 'font-weight';
    case FontStyle = 'font-style';
    case LineHeight = 'line-height';
    case LetterSpacing = 'letter-spacing';
    case TextAlign = 'text-align';
    case TextTransform = 'text-transform';
    case TextDecoration = 'text-decoration';
    case PaddingTop = 'padding-top';
    case PaddingRight = 'padding-right';
    case PaddingBottom = 'padding-bottom';
    case PaddingLeft = 'padding-left';
    case MarginTop = 'margin-top';
    case MarginRight = 'margin-right';
    case MarginBottom = 'margin-bottom';
    case MarginLeft = 'margin-left';
    case BorderWidth = 'border-width';
    case BorderStyle = 'border-style';
    case BorderRadius = 'border-radius';
    case Shadow = 'box-shadow';
    case Width = 'width';
    case MaxWidth = 'max-width';
    case Height = 'height';
    case MinHeight = 'min-height';
    case Opacity = 'opacity';
    case Transition = 'transition-duration';
    case Visibility = '--visibility';
    case Appearance = '--appear';
    case AppearanceDelay = 'animation-delay';
    case Pin = '--pin';
    case PinAfter = '--pin-after';
    case Backdrop = '--backdrop';

    public function label(): TranslatableInterface
    {
        return t('pages.style.'.$this->value);
    }

    public function word(string $keyword): TranslatableInterface
    {
        return self::FontFamily === $this ? Font::from($keyword)->label() : t('pages.style.value.'.$keyword);
    }

    public function kind(): Kind
    {
        return match ($this) {
            self::Color, self::Background, self::Overlay, self::BorderColor, self::Backdrop => Kind::Color,
            self::Picture => Kind::Picture,
            self::Position, self::FontWeight, self::FontStyle, self::TextAlign, self::TextTransform, self::TextDecoration, self::BorderStyle,
            self::PictureSize, self::PicturePosition, self::PictureRepeat, self::PictureScroll, self::Visibility, self::Appearance, self::Pin => Kind::Choice,
            self::Opacity => Kind::Fraction,
            self::Layer => Kind::Order,
            self::Transition, self::AppearanceDelay => Kind::Time,
            self::Gradient => Kind::Gradient,
            self::GradientAngle => Kind::Angle,
            self::GradientStops => Kind::Stops,
            self::Shadow => Kind::Shadow,
            self::Rotation => Kind::Turn,
            self::FontFamily => Kind::Font,
            default => Kind::Length,
        };
    }

    public function group(): Group
    {
        return match ($this) {
            self::Position, self::Left, self::Top, self::Layer, self::Rotation => Group::Place,
            self::Color, self::FontFamily, self::FontSize, self::FontWeight, self::FontStyle, self::LineHeight, self::LetterSpacing, self::TextAlign, self::TextTransform, self::TextDecoration => Group::Text,
            self::Background, self::Gradient, self::GradientAngle, self::GradientStops, self::Picture, self::Overlay, self::PictureSize, self::PicturePosition, self::PictureRepeat, self::PictureScroll => Group::Background,
            self::BorderColor, self::BorderWidth, self::BorderStyle, self::BorderRadius, self::Shadow, self::Opacity, self::Transition => Group::Decoration,
            self::PaddingTop, self::PaddingRight, self::PaddingBottom, self::PaddingLeft, self::MarginTop, self::MarginRight, self::MarginBottom, self::MarginLeft => Group::Spacing,
            self::Width, self::MaxWidth, self::Height, self::MinHeight => Group::Size,
            self::Visibility => Group::Visibility,
            self::Appearance, self::AppearanceDelay => Group::Appearance,
            self::Pin, self::PinAfter => Group::Pin,
            self::Backdrop => Group::Window,
        };
    }

    /** @return list<string> */
    public function keywords(): array
    {
        return match ($this) {
            self::Position => ['static', 'absolute'],
            self::Color, self::Background, self::Overlay, self::BorderColor, self::Backdrop => ['transparent'],
            self::Gradient => array_keys(self::GRADIENTS),
            self::PictureSize => ['cover', 'contain', 'auto'],
            self::PicturePosition => ['center', 'top', 'bottom', 'left', 'right'],
            self::PictureRepeat => ['no-repeat', 'repeat'],
            self::PictureScroll => ['scroll', 'fixed'],
            self::FontFamily => Font::names(),
            self::FontWeight => ['normal', 'bold', '100', '200', '300', '400', '500', '600', '700', '800', '900'],
            self::FontStyle => ['normal', 'italic'],
            self::TextAlign => ['left', 'center', 'right', 'justify'],
            self::TextTransform => ['none', 'uppercase', 'lowercase', 'capitalize'],
            self::TextDecoration => ['none', 'underline', 'line-through'],
            self::BorderStyle => ['none', 'solid', 'dashed', 'dotted'],
            self::MarginTop, self::MarginRight, self::MarginBottom, self::MarginLeft, self::Width, self::Height => ['auto'],
            self::MaxWidth => ['none'],
            self::Visibility => [self::HIDDEN, self::SHOWN],
            self::Appearance => [self::STATIC, 'fade', 'rise', 'fall', 'from-left', 'from-right', 'zoom'],
            self::Pin => [self::STATIC, self::TOP, self::BOTTOM],
            default => [],
        };
    }

    /** @return list<string> */
    public function units(): array
    {
        return match (true) {
            self::LineHeight === $this => ['', ...self::UNITS],
            self::PinAfter === $this => [self::PIXELS, 'vh'],
            Kind::Length === $this->kind() => self::UNITS,
            Kind::Time === $this->kind() => [self::SECONDS],
            self::GradientAngle === $this, self::Rotation === $this => [self::DEGREES],
            self::Shadow === $this => [self::PIXELS],
            self::GradientStops === $this => [self::SHARE],
            default => [],
        };
    }

    public function carrier(): string
    {
        return self::Picture === $this ? '--picture' : $this->value;
    }

    public function css(string $value): string
    {
        return match ($this) {
            self::Gradient => self::GRADIENTS[$value] ?? $value,
            self::FontFamily => Font::tryFrom($value)?->css() ?? $value,
            self::GradientStops => 1 === preg_match('/^'.self::STOP.'$/i', $value) ? $value.', '.$value : $value,
            self::PictureScroll => 'scroll,scroll,'.$value,
            self::Appearance => self::STATIC === $value ? $value : 'appear-'.$value,
            default => $value,
        };
    }

    public function paints(): bool
    {
        return \in_array($this, [self::Gradient, self::Picture], true);
    }

    public function still(): bool
    {
        return self::Transition !== $this;
    }

    public function hovers(): bool
    {
        return \in_array($this, [...self::faded(), self::Gradient, self::GradientAngle, self::GradientStops, self::BorderStyle, self::Transition], true);
    }

    /** @return list<self> */
    public static function faded(): array
    {
        return [self::Color, self::Background, self::BorderColor, self::BorderWidth, self::Shadow, self::Opacity];
    }

    public function signed(): bool
    {
        return \in_array($this, [self::Left, self::Top, self::LetterSpacing, self::MarginTop, self::MarginRight, self::MarginBottom, self::MarginLeft], true);
    }

    public function accepts(string $value): bool
    {
        $form = $this->form();

        return \in_array($value, $this->keywords(), true) || (null !== $form && 1 === preg_match('/^(?:'.$form.')$/iD', $value));
    }

    private function form(): ?string
    {
        return match ($this->kind()) {
            Kind::Choice, Kind::Gradient, Kind::Font => null,
            Kind::Color => self::COLOR,
            Kind::Picture => self::PICTURE,
            Kind::Angle => self::ANGLE,
            Kind::Stops => self::STOP.'(?:, '.self::STOP.')*',
            Kind::Fraction => self::FRACTION,
            Kind::Order => self::ORDER,
            Kind::Time => self::TIME,
            Kind::Shadow => self::SHADOW,
            Kind::Turn => '-?'.self::ANGLE,
            Kind::Length => ($this->signed() ? '-?' : '').'(?:0|'.self::NUMBER.'(?:'.implode('|', array_map(static fn (string $unit): string => preg_quote($unit, '/'), $this->units())).'))',
        };
    }
}

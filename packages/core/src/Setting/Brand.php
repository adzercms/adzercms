<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Setting;

use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Contracts\Setting\Owner;
use AdzerCMS\Contracts\Setting\Page;
use AdzerCMS\Contracts\Setting\Type;
use AdzerCMS\Contracts\Ui\Palette;
use AdzerCMS\Contracts\Ui\Scheme;
use AdzerCMS\Core\Account\Theme;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Session\Embedded;
use AdzerCMS\Core\Site\Zones;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Clock\now;
use function Symfony\Component\Translation\t;

final class Brand implements Owner
{
    public const TITLE = 'brand.title';
    public const TITLE_ACCENT = 'brand.title_accent';
    public const TITLE_ENDING = 'brand.title_ending';
    public const LOGO = 'brand.logo';
    public const LOGO_DARK = 'brand.logo_dark';
    public const LOGO_TITLE = 'brand.logo_title';
    public const ICON = 'brand.icon';
    public const THEME = 'brand.theme';
    public const LAYOUT = 'brand.layout';
    public const COLOR = 'brand.color';
    public const FOOTER = 'brand.footer';
    public const SINCE = 'brand.since';
    public const CABINET_URL = 'brand.cabinet_url';
    public const CARD = 'brand_card';

    private readonly ?Palette $palette;

    /** @param iterable<Palette> $palettes */
    public function __construct(
        private readonly Settings $settings,
        private readonly Images $images,
        private readonly UrlGeneratorInterface $urls,
        private readonly Security $security,
        private readonly RequestStack $requests,
        private readonly Zones $zones,
        #[AutowireIterator(Palette::class)]
        iterable $palettes,
    ) {
        $this->palette = [...$palettes][0] ?? null;
    }

    public function settingFields(): array
    {
        return [
            new Field(self::TITLE, t('core.setting.title'), page: Page::Brand, zoned: true),
            new Field(self::TITLE_ACCENT, t('core.setting.title_accent'), page: Page::Brand, zoned: true),
            new Field(self::TITLE_ENDING, t('core.setting.title_ending'), page: Page::Brand, zoned: true),
            self::logoField(),
            self::darkLogoField(),
            new Field(self::LOGO_TITLE, t('core.setting.logo_title'), Type::Toggle, page: Page::Brand, zoned: true),
            self::iconField(),
            new Field(self::THEME, t('core.setting.theme'), Type::Choice, choices: self::themes(), page: Page::Brand),
            new Field(self::LAYOUT, t('core.setting.layout'), Type::Choice, choices: self::choices(Layout::cases()), page: Page::Brand),
            ...null === $this->palette ? [] : [self::colorField($this->palette)],
            new Field(self::FOOTER, t('core.setting.footer'), Type::Markup, page: Page::Brand, zoned: true),
            new Field(self::SINCE, t('core.setting.since'), Type::Decimal, page: Page::Brand),
            new Field(self::CABINET_URL, t('core.setting.cabinet_url'), Type::Url, page: Page::Brand, zoned: true),
        ];
    }

    /** @return array<string, TranslatableInterface> */
    public static function themes(): array
    {
        return self::choices(Theme::cases());
    }

    public function title(): string
    {
        $title = $this->settings->get(self::TITLE);

        return '' === $title ? $this->zones->name() : $title;
    }

    public function titleEnding(): string
    {
        $ending = $this->settings->get(self::TITLE_ENDING);

        return '' === $ending ? '' : ' '.$ending;
    }

    /** @return array{string, string, string} */
    public function titleParts(): array
    {
        $title = $this->title();
        $accent = $this->settings->get(self::TITLE_ACCENT);
        $at = '' === $accent ? false : mb_strpos($title, $accent);

        return false === $at ? [$title, '', ''] : [mb_substr($title, 0, $at), $accent, mb_substr($title, $at + mb_strlen($accent))];
    }

    /** @return array<string, array{mark: ?string, picture: ?string}> */
    public function logos(Theme $theme): array
    {
        $light = null === $this->images->path(self::logoField()) ? null : self::logoField();
        $dark = null === $this->images->path(self::darkLogoField()) ? $light : self::darkLogoField();
        $fields = match (true) {
            Theme::System === $theme && null !== $light && $dark !== $light => [Theme::Light->value => $light, Theme::Dark->value => $dark],
            Theme::Dark === $theme => ['' => $dark],
            default => ['' => $light],
        };

        return array_map($this->drawn(...), array_filter($fields));
    }

    public function logo(): ?string
    {
        return $this->image(self::logoField());
    }

    public function card(): ?string
    {
        return null === $this->cardLogo() ? null : $this->urls->generate(self::CARD, [], UrlGeneratorInterface::ABSOLUTE_URL);
    }

    public function cardLogo(): ?string
    {
        return \extension_loaded('imagick') ? $this->images->path(self::logoField()) : null;
    }

    public function paperLogo(): ?string
    {
        return $this->images->dataUri(self::logoField());
    }

    public function titled(): bool
    {
        return $this->settings->on(self::LOGO_TITLE);
    }

    public function footer(): string
    {
        return $this->settings->get(self::FOOTER);
    }

    public function years(): string
    {
        $year = (int) now()->format('Y');
        $since = $this->settings->int(self::SINCE, $year);

        return $since > 0 && $since < $year ? $since.'–'.$year : (string) $year;
    }

    public function cabinetUrl(): string
    {
        return $this->settings->get(self::CABINET_URL);
    }

    public function icon(): ?string
    {
        return $this->image(self::iconField());
    }

    public function iconFile(): ?string
    {
        return \extension_loaded('imagick') ? $this->images->path(self::iconField()) : null;
    }

    public function iconVersion(): ?string
    {
        return \extension_loaded('imagick') ? $this->images->version(self::iconField()) : null;
    }

    public function theme(): Theme
    {
        $request = $this->requests->getMainRequest();
        $user = null !== $request && null !== Embedded::app($request) ? null : $this->security->getUser();

        return ($user instanceof User ? $user->getTheme() : null)
            ?? Theme::tryFrom($request?->cookies->getString(Theme::COOKIE) ?? '')
            ?? Theme::tryFrom($this->settings->get(self::THEME))
            ?? Theme::Light;
    }

    public function layout(): Layout
    {
        return Layout::tryFrom($this->settings->get(self::LAYOUT)) ?? Layout::Side;
    }

    public function color(): ?string
    {
        $picked = null === $this->palette ? null : $this->settings->palette(self::colorField($this->palette));

        return $picked instanceof Scheme ? $picked->color : $picked;
    }

    private function image(Field $field): ?string
    {
        return $this->images->url($field, UrlGeneratorInterface::ABSOLUTE_URL);
    }

    /**
     * @param list<Theme|Layout> $cases
     *
     * @return array<string, TranslatableInterface>
     */
    private static function choices(array $cases): array
    {
        return array_combine(
            array_map(static fn (Theme|Layout $case): string => $case->value, $cases),
            array_map(static fn (Theme|Layout $case): TranslatableInterface => $case->label(), $cases),
        );
    }

    /** @return array{mark: ?string, picture: ?string} */
    private function drawn(Field $field): array
    {
        $mark = $this->images->themedSvg($field);

        return ['mark' => $mark, 'picture' => null === $mark ? $this->images->dataUri($field) : null];
    }

    private static function logoField(): Field
    {
        return new Field(self::LOGO, t('core.setting.logo'), Type::Image, page: Page::Brand, zoned: true);
    }

    private static function darkLogoField(): Field
    {
        return new Field(self::LOGO_DARK, t('core.setting.logo_dark'), Type::Image, page: Page::Brand, zoned: true);
    }

    private static function iconField(): Field
    {
        return new Field(self::ICON, t('core.setting.icon'), Type::Image, page: Page::Brand, zoned: true);
    }

    private static function colorField(Palette $palette): Field
    {
        return new Field(self::COLOR, t('core.setting.brand_color'), Type::Palette, page: Page::Brand, schemes: $palette->schemes());
    }
}

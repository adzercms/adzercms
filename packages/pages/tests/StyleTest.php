<?php

declare(strict_types=1);

namespace AdzerCMS\Pages\Tests;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Tests\Browser;
use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\Pages\BlockStyle;
use AdzerCMS\Pages\Entity\Page;
use AdzerCMS\Pages\Entity\PageBlock;
use AdzerCMS\Pages\Pictures;
use AdzerCMS\Pages\Style\Font;
use AdzerCMS\Pages\Style\Property;
use AdzerCMS\Pages\Style\Screen;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

final class StyleTest extends SchemaTestCase
{
    use Browser;

    #[Group('ACMS-PAGE-0024')]
    #[Group('ACMS-US-0070')]
    public function testBlockStyleGoesToThePageAsCssOfItsScreens(): void
    {
        $block = $this->block();

        $style = BlockStyle::rules([
            'title' => ['tablet' => ['font-size' => '24px', 'margin-left' => 'auto']],
            '' => ['phone-narrow' => ['padding-top' => '0'], 'phone' => ['padding-top' => '1rem'], 'tablet-wide' => ['color' => '#445566'], 'desktop' => ['color' => '#1a2b3c', 'padding-top' => '2rem']],
        ], null);
        self::assertIsArray($style);
        $block->restyle($style);
        $this->em->flush();

        $page = $this->client->request('GET', '/');
        self::assertResponseIsSuccessful();
        $id = 'block-'.$block->getId();
        self::assertSame($id, $page->filter('.site-text')->attr('id'), 'the section of the block carries its anchor');
        self::assertSame(BlockStyle::BASE.'#'.$id.'{color:#1a2b3c;padding-top:2rem}'
            .'@media (max-width:'.Screen::TabletWide->width().'px){#'.$id.'{color:#445566}}'
            .'@media (max-width:'.Screen::Tablet->width().'px){#'.$id.' [data-element=title]{font-size:24px;margin-left:auto}}'
            .'@media (max-width:'.Screen::Phone->width().'px){#'.$id.'{padding-top:1rem}}'
            .'@media (max-width:'.Screen::PhoneNarrow->width().'px){#'.$id.'{padding-top:0}}', $page->filter('head style')->last()->text(), 'the computer rules go for every width, the rules of a narrower width follow those of a wider one');
    }

    #[Group('ACMS-PAGE-0027')]
    #[Group('ACMS-PAGE-0040')]
    public function testBackgroundPictureGoesUnderItsShade(): void
    {
        $pictures = self::service(Pictures::class);
        $name = $pictures->store($this->picture('cover.png'));
        $block = $this->block();

        $style = BlockStyle::rules(['' => ['desktop' => ['background-image' => $name, '--overlay' => '#00000080', 'background-attachment' => 'fixed'], 'phone' => ['--overlay' => '#0000']]], $pictures);
        self::assertIsArray($style);
        $block->restyle($style);
        $this->em->flush();

        $id = 'block-'.$block->getId();
        self::assertSame(BlockStyle::BASE.'#'.$id.'{--picture:url("'.$pictures->entry($name)['src'].'");background-image:'.BlockStyle::PAINT.';--overlay:#00000080;background-attachment:scroll,scroll,fixed}'
            .'@media (max-width:'.Screen::Phone->width().'px){#'.$id.'{--overlay:#0000}}', $this->client->request('GET', '/')->filter('head style')->last()->text(), 'the picture goes under the shade of its width at the address of the album');

        $refusal = BlockStyle::rules(['' => ['desktop' => ['background-image' => str_repeat('a', 32).'.webp']]], $pictures);
        self::assertInstanceOf(Refusal::class, $refusal, 'a name outside the album is refused');
    }

    #[Group('ACMS-PAGE-0039')]
    #[Group('ACMS-PAGE-0040')]
    public function testGradientGoesAsALayerThatEveryScreenAndStateChangesApart(): void
    {
        $block = $this->block();

        $style = BlockStyle::rules([
            '' => ['desktop' => ['--gradient' => 'linear', '--gradient-angle' => '45deg', '--gradient-stops' => 'rgba(0, 0, 0, 0) 20%, #112233'], 'phone' => ['--gradient-angle' => '90deg']],
            'e1' => ['tablet' => ['--gradient' => 'radial', '--gradient-stops' => '#fff']],
            'e1:hover' => ['desktop' => ['--gradient' => 'none']],
        ], null);
        self::assertIsArray($style);
        $block->restyle($style);
        $this->em->flush();

        $id = 'block-'.$block->getId();
        $image = ';background-image:'.BlockStyle::PAINT;
        self::assertSame(BlockStyle::BASE.'#'.$id.'{--gradient:linear-gradient(var(--gradient-angle),var(--gradient-stops))'.$image.';--gradient-angle:45deg;--gradient-stops:rgba(0, 0, 0, 0) 20%, #112233}'
            .'@media (hover:hover){#'.$id.' [data-element=e1]:hover{--gradient:none'.$image.'}}'
            .'@media (max-width:'.Screen::Tablet->width().'px){#'.$id.' [data-element=e1]{--gradient:radial-gradient(var(--gradient-stops))'.$image.';--gradient-stops:#fff, #fff}}'
            .'@media (max-width:'.Screen::Phone->width().'px){#'.$id.'{--gradient-angle:90deg}}', $this->client->request('GET', '/')->filter('head style')->last()->text(), 'a rule of the angle keeps the layers, one color fills the target in the browsers that take two stops at least');
    }

    #[Group('ACMS-PAGE-0037')]
    #[Group('ACMS-PAGE-0038')]
    public function testHoverOfAnElementGoesToThePointedScreensAndFadesBothWays(): void
    {
        $block = $this->block();

        $style = BlockStyle::rules([
            'e1' => ['desktop' => ['color' => '#112233']],
            'e1:hover' => ['desktop' => ['color' => '#445566', 'transition-duration' => '0.3s'], 'phone' => ['opacity' => '0.5']],
            'e2:link-hover' => ['desktop' => ['border-style' => 'solid', 'transition-duration' => '1s']],
        ], null);
        self::assertIsArray($style);
        $block->restyle($style);
        $this->em->flush();

        $id = 'block-'.$block->getId();
        $fade = static fn (string $time): string => '{transition:color '.$time.',background-color '.$time.',border-color '.$time.',border-width '.$time.',box-shadow '.$time.',opacity '.$time.'}';
        self::assertSame(BlockStyle::BASE.'#'.$id.' [data-element=e1]{color:#112233}#'.$id.' [data-element=e1]'.$fade('0.3s').'#'.$id.' [data-element=e2] a'.$fade('1s')
            .'@media (hover:hover){#'.$id.' [data-element=e1]:hover{color:#445566}#'.$id.' [data-element=e2] a:hover{border-style:solid}}'
            .'@media (max-width:'.Screen::Phone->width().'px) and (hover:hover){#'.$id.' [data-element=e1]:hover{opacity:0.5}}', $this->client->request('GET', '/')->filter('head style')->last()->text());
    }

    #[Group('ACMS-PAGE-0030')]
    #[Group('ACMS-PAGE-0033')]
    #[Group('ACMS-PAGE-0037')]
    public function testShadowAndRotationGoToThePageAsTheyStand(): void
    {
        $block = $this->block();

        $style = BlockStyle::rules([
            '' => ['desktop' => ['box-shadow' => '0 -4px 24px 2px rgba(0, 0, 0, 0.2)']],
            'e1' => ['desktop' => ['rotate' => '-15deg'], 'phone' => ['rotate' => '0deg']],
            'e1:hover' => ['desktop' => ['box-shadow' => '0px 0px 0px 0px transparent']],
        ], null);
        self::assertIsArray($style);
        $block->restyle($style);
        $this->em->flush();

        $id = 'block-'.$block->getId();
        self::assertSame(BlockStyle::BASE.'#'.$id.'{box-shadow:0 -4px 24px 2px rgba(0, 0, 0, 0.2)}#'.$id.' [data-element=e1]{rotate:-15deg}'
            .'@media (hover:hover){#'.$id.' [data-element=e1]:hover{box-shadow:0px 0px 0px 0px transparent}}'
            .'@media (max-width:'.Screen::Phone->width().'px){#'.$id.' [data-element=e1]{rotate:0deg}}', $this->client->request('GET', '/')->filter('head style')->last()->text());
    }

    #[Group('ACMS-PAGE-0044')]
    public function testHiddenTargetIsAbsentFromTheWidthOfItsWordDownToTheOneThatShowsIt(): void
    {
        $block = $this->block();

        $style = BlockStyle::rules([
            '' => ['desktop' => ['--visibility' => 'hidden', 'color' => '#112233'], 'phone' => ['--visibility' => 'shown']],
            'e1' => ['desktop' => ['--visibility' => 'shown'], 'tablet' => ['--visibility' => 'hidden'], 'phone' => ['--visibility' => 'hidden']],
            'e2' => ['tablet-wide' => ['--visibility' => 'hidden'], 'tablet' => ['--visibility' => 'shown'], 'phone-narrow' => ['--visibility' => 'hidden']],
        ], null);
        self::assertIsArray($style);
        $block->restyle($style);
        $this->em->flush();

        $id = 'block-'.$block->getId();
        self::assertSame(BlockStyle::BASE.'#'.$id.'{color:#112233}'
            .'@media (width>'.Screen::Phone->width().'px){#'.$id.'{display:none}}'
            .'@media (max-width:'.Screen::Tablet->width().'px){#'.$id.' [data-element=e1]{display:none}}'
            .'@media (max-width:'.Screen::TabletWide->width().'px) and (width>'.Screen::Tablet->width().'px){#'.$id.' [data-element=e2]{display:none}}'
            .'@media (max-width:'.Screen::PhoneNarrow->width().'px){#'.$id.' [data-element=e2]{display:none}}', $this->client->request('GET', '/')->filter('head style')->last()->text());
    }

    #[Group('ACMS-PAGE-0047')]
    #[Group('ACMS-PAGE-0048')]
    public function testAppearanceGoesByScreensAndBringsItsScriptOnlyToThePageThatHasIt(): void
    {
        $block = $this->block();
        $brought = fn (): int => $this->client->request('GET', '/')->filter('head link[href*="/pages/appear"], head script[src*="/pages/appear"][blocking="render"]')->count();

        $style = BlockStyle::rules(['' => ['phone' => ['--appear' => 'none']]], null);
        self::assertIsArray($style);
        $block->restyle($style);
        $this->em->flush();
        self::assertSame(0, $brought());

        $style = BlockStyle::rules(['e1' => ['desktop' => ['--appear' => 'from-left', 'animation-delay' => '0.3s'], 'phone' => ['--appear' => 'none']]], null);
        self::assertIsArray($style);
        $block->restyle($style);
        $this->em->flush();
        self::assertSame(2, $brought());

        $id = 'block-'.$block->getId();
        self::assertSame(BlockStyle::BASE.'#'.$id.' [data-element=e1]{--appear:appear-from-left;animation-delay:0.3s}'
            .'@media (max-width:'.Screen::Phone->width().'px){#'.$id.' [data-element=e1]{--appear:none}}', $this->client->getCrawler()->filter('head style')->last()->text());

        preg_match_all('/@keyframes ([\w-]+)/', (string) file_get_contents(\dirname(__DIR__).'/public/appear.css'), $drawn);
        self::assertEqualsCanonicalizing(array_map(Property::Appearance->css(...), Property::Appearance->keywords()), [Property::STATIC, ...$drawn[1]]);
    }

    #[Group('ACMS-PAGE-0054')]
    #[Group('ACMS-PAGE-0055')]
    #[Group('ACMS-UI-0213')]
    #[Group('ACMS-US-0070')]
    public function testPinnedBlockKeepsToItsEdgeByScreensAndBringsItsScriptOnlyToThePageThatHasIt(): void
    {
        $block = $this->block();
        $restyle = function (array $rules) use ($block): void {
            $style = BlockStyle::rules($rules, null);
            self::assertIsArray($style);
            $block->restyle($style);
            $this->em->flush();
        };
        $brought = fn (): int => $this->client->request('GET', '/')->filter('head link[href*="/pages/pin"], head script[src*="/pages/pin"][blocking="render"]')->count();

        $block->mark('bar', true);
        $restyle(['' => ['desktop' => ['--pin' => 'top']]]);
        self::assertSame(0, $brought(), 'a window of the page is not pinned');
        self::assertStringNotContainsString('position:', $this->client->getCrawler()->filter('head style')->last()->text());

        $block->mark('', false);
        $restyle(['' => [
            'desktop' => ['--pin' => 'top', 'background-color' => '#112233'],
            'tablet' => ['--pin-after' => '50vh'],
            'phone' => ['--pin' => 'bottom'],
            'phone-narrow' => ['--pin' => 'none'],
        ]]);
        self::assertSame(2, $brought());

        $selector = '#block-'.$block->getId();
        $ground = ';z-index:20;background-color:var(--surface)}}';
        [$tablet, $phone, $narrow] = array_map(static fn (Screen $screen): int => (int) $screen->width(), [Screen::Tablet, Screen::Phone, Screen::PhoneNarrow]);
        self::assertSame(BlockStyle::BASE
            .'@media screen and (width>'.$tablet.'px){'.$selector.'{position:sticky;top:var(--pinned,0px)'.$ground
            .'@media screen and (max-width:'.$tablet.'px) and (width>'.$phone.'px){'.$selector.'{position:fixed;inset:var(--pinned,0px) 0 auto'.$ground
            .'@media screen and (max-width:'.$phone.'px) and (width>'.$narrow.'px){'.$selector.'{position:fixed;inset:auto 0 var(--docked,0px)'.$ground
            .$selector.'{--pin:top;background-color:#112233}'
            .'@media (max-width:'.$tablet.'px){'.$selector.'{--pin-after:50vh}}'
            .'@media (max-width:'.$phone.'px){'.$selector.'{--pin:bottom}}'
            .'@media (max-width:'.$narrow.'px){'.$selector.'{--pin:none}}', $this->client->getCrawler()->filter('head style')->last()->text(), 'the background of the owner goes over the ground of a pinned block');
    }

    #[Group('ACMS-PAGE-0045')]
    #[Group('ACMS-UI-0205')]
    #[Group('ACMS-US-0070')]
    public function testPageLoadsOnlyTheFontsOfItsBlocks(): void
    {
        $block = $this->block();
        $style = BlockStyle::rules(['' => ['desktop' => ['font-family' => 'playfair-display']], 'title' => ['phone' => ['font-family' => 'playfair-display']]], null);
        self::assertIsArray($style);
        $block->restyle($style);
        $this->em->flush();

        $page = $this->client->request('GET', '/');
        $face = "{font-family:'Playfair Display',serif;--font:'Playfair Display',serif;--font-display:'Playfair Display',serif}";
        $id = 'block-'.$block->getId();
        self::assertSame(BlockStyle::BASE.'#'.$id.$face.'@media (max-width:'.Screen::Phone->width().'px){#'.$id.' [data-element=title]'.$face.'}', $page->filter('head style')->last()->text(), 'the font of a block takes the place of the faces of the design in it');
        $files = array_map(static fn (string $address): string => preg_replace('~^.*/pages/fonts/([a-z-]+)-[\w-]{7}\.~', '$1.', $address) ?? '', $page->filter('head link[href*="/pages/fonts/"]')->extract(['href']));
        self::assertSame(['playfair-display-cyrillic.woff2', 'playfair-display-latin.woff2', 'playfair-display-rouble.woff2', 'playfair-display.css'], $files);
    }

    #[Group('ACMS-PAGE-0046')]
    public function testEveryFontOfTheListKeepsItsFilesInThePackage(): void
    {
        foreach (Font::cases() as $font) {
            $files = \dirname(__DIR__).'/public/fonts/'.$font->value;
            $sheet = (string) file_get_contents($files.'.css');
            preg_match_all("/font-family: '([^']+)'/", $sheet, $families);
            preg_match_all("/url\('([^']+)'\)/", $sheet, $named);

            self::assertSame([$font->family()], array_values(array_unique($families[1])));
            self::assertEqualsCanonicalizing(array_map(basename(...), glob($files.'-{,italic-}{cyrillic,latin,latin-ext,rouble}.woff2', \GLOB_BRACE) ?: []), $named[1]);
            self::assertFileExists($files.'.txt');
        }
    }

    /** @param array<mixed> $rules */
    #[Group('ACMS-PAGE-0024')]
    #[Group('ACMS-PAGE-0037')]
    #[Group('ACMS-PAGE-0033')]
    #[DataProvider('refused')]
    public function testStyleOutsideItsListIsRefused(array $rules): void
    {
        $refusal = BlockStyle::rules($rules, null);

        self::assertInstanceOf(Refusal::class, $refusal);
        self::assertSame(self::phrase('pages.refusal.style'), self::phrase($refusal->reason));
    }

    /** @return iterable<string, array{array<mixed>}> */
    public static function refused(): iterable
    {
        yield 'property outside the list' => [['' => ['desktop' => ['display' => 'none']]]];
        yield 'placement outside its words' => [['title' => ['desktop' => ['position' => 'fixed']]]];
        yield 'place of the block itself' => [['' => ['desktop' => ['left' => '10%']]]];
        yield 'shade of a window at an element' => [['title' => ['desktop' => ['--backdrop' => '#000000']]]];
        yield 'pinning of an element' => [['title' => ['desktop' => ['--pin' => 'top']]]];
        yield 'scroll before the show outside its units' => [['' => ['desktop' => ['--pin-after' => '10%']]]];
        yield 'rotation of the block itself' => [['' => ['desktop' => ['rotate' => '10deg']]]];
        yield 'rotation of the state' => [['title:hover' => ['desktop' => ['rotate' => '10deg']]]];
        yield 'shadow without its color' => [['' => ['desktop' => ['box-shadow' => '0px 4px 20px 0px']]]];
        yield 'shadow with a blur below zero' => [['' => ['desktop' => ['box-shadow' => '0px 4px -20px 0px #000']]]];
        yield 'layer outside the whole numbers' => [['title' => ['desktop' => ['z-index' => '1.5']]]];
        yield 'value outside the form of its property' => [['' => ['desktop' => ['color' => '#fff;background:url(//x)']]]];
        yield 'gradient outside its words' => [['' => ['desktop' => ['--gradient' => 'conic']]]];
        yield 'gradient color outside the form' => [['' => ['desktop' => ['--gradient-stops' => '#fff, url(//x)']]]];
        yield 'font outside the list' => [['' => ['desktop' => ['font-family' => 'arial']]]];
        yield 'word of the list in capitals' => [['' => ['desktop' => ['font-family' => 'Inter']]]];
        yield 'unknown screen width' => [['' => ['watch' => ['color' => '#fff']]]];
        yield 'element key outside its form' => [['Title}' => ['desktop' => ['color' => '#fff']]]];
        yield 'state outside its list' => [['title:focus' => ['desktop' => ['color' => '#fff']]]];
        yield 'state of the block itself' => [[':hover' => ['desktop' => ['color' => '#fff']]]];
        yield 'property outside the state' => [['title:hover' => ['desktop' => ['font-size' => '24px']]]];
        yield 'transition out of the state' => [['title' => ['desktop' => ['transition-duration' => '0.3s']]]];
        yield 'appearance of the state' => [['title:hover' => ['desktop' => ['--appear' => 'fade']]]];
        yield 'transition outside the form of its value' => [['title:hover' => ['desktop' => ['transition-duration' => '300']]]];
    }

    private function block(): PageBlock
    {
        $page = new Page('Home', Page::ROOT);
        $page->edit('Home', Page::ROOT, null, true, null);
        $block = new PageBlock($page, 'text', ['title' => 'About us', 'text' => 'We build networks']);
        $this->em->persist($page);
        $this->em->persist($block);
        $this->em->flush();

        return $block;
    }
}

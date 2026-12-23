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
    public function testBackgroundPictureGoesUnderItsShade(): void
    {
        $pictures = self::service(Pictures::class);
        $name = $pictures->store($this->picture('cover.png'));
        $block = $this->block();

        $style = BlockStyle::rules(['' => ['desktop' => ['background-image' => $name, '--overlay' => '#00000080'], 'phone' => ['--overlay' => '#0000']]], $pictures);
        self::assertIsArray($style);
        $block->restyle($style);
        $this->em->flush();

        $id = 'block-'.$block->getId();
        self::assertSame(BlockStyle::BASE.'#'.$id.'{background-image:linear-gradient(var(--overlay),var(--overlay)),url("'.$pictures->entry($name)['src'].'");--overlay:#00000080}'
            .'@media (max-width:'.Screen::Phone->width().'px){#'.$id.'{--overlay:#0000}}', $this->client->request('GET', '/')->filter('head style')->last()->text(), 'the picture goes under the shade of its width at the address of the album');

        $refusal = BlockStyle::rules(['' => ['desktop' => ['background-image' => str_repeat('a', 32).'.webp']]], $pictures);
        self::assertInstanceOf(Refusal::class, $refusal, 'a name outside the album is refused');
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
        $fade = static fn (string $time): string => '{transition:color '.$time.',background-color '.$time.',border-color '.$time.',border-width '.$time.',opacity '.$time.'}';
        self::assertSame(BlockStyle::BASE.'#'.$id.' [data-element=e1]{color:#112233}#'.$id.' [data-element=e1]'.$fade('0.3s').'#'.$id.' [data-element=e2] a'.$fade('1s')
            .'@media (hover:hover){#'.$id.' [data-element=e1]:hover{color:#445566}#'.$id.' [data-element=e2] a:hover{border-style:solid}}'
            .'@media (max-width:'.Screen::Phone->width().'px) and (hover:hover){#'.$id.' [data-element=e1]:hover{opacity:0.5}}', $this->client->request('GET', '/')->filter('head style')->last()->text());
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
        yield 'layer outside the whole numbers' => [['title' => ['desktop' => ['z-index' => '1.5']]]];
        yield 'value outside the form of its property' => [['' => ['desktop' => ['color' => '#fff;background:url(//x)']]]];
        yield 'unknown screen width' => [['' => ['watch' => ['color' => '#fff']]]];
        yield 'element key outside its form' => [['Title}' => ['desktop' => ['color' => '#fff']]]];
        yield 'state outside its list' => [['title:focus' => ['desktop' => ['color' => '#fff']]]];
        yield 'state of the block itself' => [[':hover' => ['desktop' => ['color' => '#fff']]]];
        yield 'property outside the state' => [['title:hover' => ['desktop' => ['font-size' => '24px']]]];
        yield 'transition out of the state' => [['title' => ['desktop' => ['transition-duration' => '0.3s']]]];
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

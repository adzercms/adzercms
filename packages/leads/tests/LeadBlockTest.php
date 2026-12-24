<?php

declare(strict_types=1);

namespace AdzerCMS\Leads\Tests;

use AdzerCMS\Core\Security\CsrfGuard;
use AdzerCMS\Core\Tests\Browser;
use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\Leads\Intake;
use AdzerCMS\Leads\Repository\LeadRepository;
use AdzerCMS\Pages\Entity\Page;
use AdzerCMS\Pages\Entity\PageBlock;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\DomCrawler\Crawler;

final class LeadBlockTest extends SchemaTestCase
{
    use Browser;

    private const PAGE = '/contacts';
    private const TOPIC = 'Question';

    #[Group('ACMS-LEAD-0024')]
    #[Group('ACMS-LEAD-0022')]
    #[Group('ACMS-LEAD-0023')]
    #[Group('ACMS-US-0040')]
    public function testPageBlockTakesTheRequestAtItsPlaceWithTheTopicOfTheOwner(): void
    {
        $page = new Page('Contacts', self::PAGE);
        $page->edit('Contacts', self::PAGE, null, true, null);
        $this->em->persist($page);
        $block = new PageBlock($page, 'lead', ['title' => 'Write to us', 'text' => 'We answer within a day', Intake::TOPIC => self::TOPIC]);
        $block->place(0);
        $this->em->persist($block);
        $this->em->flush();

        $shown = $this->client->request('GET', self::PAGE);
        self::assertResponseIsSuccessful();
        self::assertTrue($this->client->getResponse()->headers->hasCacheControlDirective('public'), 'shared caches keep a page with the form');
        self::assertSame(['Write to us', 'We answer within a day'], [$shown->filter('h1')->text(), $shown->filter('.prose')->text()]);
        $form = $shown->filter('[data-lead-form]');
        self::assertSame(self::TOPIC, $form->filter('input[name="'.Intake::TOPIC.'"]')->attr('value'));

        $guard = $this->fragment((string) $form->attr('data-window'), self::PAGE)->filter('[data-lead-guard] input')->each(static fn (Crawler $field): array => [$field->attr('name'), (string) $field->attr('value')]);
        self::assertContains(CsrfGuard::FIELD, array_column($guard, 0));
        $taken = $this->client->request(
            'POST',
            (string) $form->filter('form')->attr('hx-post'),
            [Intake::EMAIL => 'anna@site.test', Intake::TOPIC => self::TOPIC] + array_column($guard, 1, 0),
            server: ['HTTP_HX-Request' => 'true'],
        )->filter((string) $form->attr('hx-select'));

        self::assertStringContainsString(self::phrase('leads.window.taken'), $taken->text(), 'the acceptance takes the place of the form');
        $lead = self::service(LeadRepository::class)->findOneBy([]) ?? self::fail('the request is not filed');
        self::assertSame([self::TOPIC, 'anna@site.test', self::PAGE], [$lead->getTopic(), $lead->getEmail(), $lead->getPage()]);
    }
}

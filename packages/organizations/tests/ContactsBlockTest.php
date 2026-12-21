<?php

declare(strict_types=1);

namespace AdzerCMS\Organizations\Tests;

use AdzerCMS\Core\Setting\Toggle;
use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\Organizations\Entity\Organization;
use AdzerCMS\Organizations\Organizations;
use AdzerCMS\Organizations\Site\ContactsBlock;
use AdzerCMS\Pages\Entity\Page;
use AdzerCMS\Pages\Entity\PageBlock;
use AdzerCMS\Pages\Pictures;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\DomCrawler\Crawler;

final class ContactsBlockTest extends SchemaTestCase
{
    #[Group('ACMS-CORE-1161')]
    #[Group('ACMS-CORE-1160')]
    #[Group('ACMS-CORE-1165')]
    #[Group('ACMS-CORE-1189')]
    #[Group('ACMS-US-0070')]
    public function testContactsBlockShowsFirstActiveOperatorOrganizationWithContactPageSchema(): void
    {
        $organization = new Organization();
        $values = ['name' => 'Operator LLC', 'inn' => '7701234567', 'kpp' => '770101001', 'active' => Toggle::On->value,
            'phone' => '8 800 555-35-35', 'email' => 'info@operator.test', 'site' => 'https://operator.test'];
        self::assertNull(self::service(Organizations::class)->save($organization, $values + array_map(static fn (): string => '', Organizations::values($organization))));
        $page = new Page('Contacts', '/contacts');
        $page->edit('Contacts', '/contacts', null, true, null);
        $this->em->persist($page);
        $block = new PageBlock($page, 'contacts', ['title' => 'Contacts']);
        $block->place(0);
        $this->em->persist($block);
        $this->em->flush();

        $crawler = $this->client->request('GET', '/contacts');
        self::assertResponseIsSuccessful();

        self::assertSame('8 800 555-35-35', $crawler->filter('a[href="tel:+78005553535"]')->text(), 'the phone shows in full with its dial link');
        self::assertCount(1, $crawler->filter('a[href="mailto:info@operator.test"]'));
        self::assertSame(
            [self::phrase('organizations.column.inn') => '7701234567', self::phrase('organizations.form.kpp') => '770101001'],
            array_combine($crawler->filter('.site-facts dt')->each(static fn (Crawler $term): string => $term->text()), $crawler->filter('.site-facts dd')->each(static fn (Crawler $fact): string => $fact->text())),
            'only filled requisites are listed',
        );
        $contact = array_values(array_filter(self::graph($crawler), static fn (array $node): bool => 'ContactPage' === $node['@type']))[0] ?? self::fail('no ContactPage');
        self::assertSame(['@type' => 'Organization', 'name' => 'Operator LLC', 'legalName' => 'Operator LLC', 'taxID' => '7701234567',
            'telephone' => '8 800 555-35-35', 'email' => 'info@operator.test', 'url' => 'https://operator.test'], $contact['mainEntity']);
        $data = self::service(ContactsBlock::class)->data([], self::service(Pictures::class));
        self::assertSame(['Operator LLC', ['phone', 'email', 'site'], ['inn', 'kpp']], [$data['short'] ?? null, array_keys($data['contacts'] ?? []), array_keys($data['requisites'] ?? [])], 'a design template takes the name, contacts and requisites by field key');

        $organization->setActive(false);
        $this->em->flush();

        self::assertCount(0, $this->client->request('GET', '/contacts')->filter('.site-facts'), 'without an active operator organization the block is empty');
    }

    /** @return list<array<string, mixed>> */
    private static function graph(Crawler $page): array
    {
        return json_decode($page->filter('script[type="application/ld+json"]')->text(), true, 16, \JSON_THROW_ON_ERROR)['@graph'];
    }
}

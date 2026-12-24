<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Site;

use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Repository\LoginRepository;
use AdzerCMS\Core\Security\ZoneArrival;
use AdzerCMS\Core\Setting\Language;
use AdzerCMS\Core\Site\ZoneLinks;
use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\Browser;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\Core\Tests\Site\Fixture\Signpost;
use AdzerCMS\Core\Tests\SplitHosts;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\HttpFoundation\RequestStack;

use function Symfony\Component\Clock\now;

final class ZoneLinksTest extends SchemaTestCase
{
    use Accounts;
    use Browser;
    use Configuration;
    use SplitHosts;

    private const string PAGE = '/inside/tales?part=2';
    private const string ACCOUNT = '/fixture/account';

    #[Group('ACMS-CORE-1318')]
    #[Group('ACMS-CORE-1321')]
    #[Group('ACMS-UI-0230')]
    #[Group('ACMS-US-0107')]
    public function testLinkOpensTheSamePageOfTheOtherZoneAndItsRootWithoutThePage(): void
    {
        $this->translate();

        $page = ['ru' => self::SITE.'/signpost/tales', 'en' => self::ZONE.'/signpost/tales', 'x-default' => self::SITE.'/signpost/tales'];
        self::assertEquals(['links' => ['en' => $page['en'].'?part=2'], 'alternates' => $page], $this->shown(self::SITE.'/signpost/tales?part=2'));
        self::assertEquals(['links' => ['ru' => $page['ru']], 'alternates' => $page], $this->shown($page['en']));

        self::assertSame(['links' => ['en' => self::ZONE.'/'], 'alternates' => []], $this->shown(self::SITE.'/signpost/'.Signpost::LOCAL));
        self::assertSame(['links' => ['ru' => self::SITE.'/signpost/'.Signpost::UNLISTED], 'alternates' => []], $this->shown(self::ZONE.'/signpost/'.Signpost::UNLISTED), 'a page out of the list keeps its address');
        self::assertSame(['links' => ['ru' => self::CABINET.self::PAGE], 'alternates' => []], $this->shown(self::ZONE.self::PAGE));

        $requests = self::service(RequestStack::class);
        $requests->push($this->client->getRequest()->duplicate(attributes: []));
        self::assertSame([self::SITE.'/'], array_column(self::service(ZoneLinks::class)->all(), 'address'), 'the page of an error has no pair');
        $requests->pop();
    }

    #[Group('ACMS-CORE-1318')]
    #[Group('ACMS-CORE-1330')]
    #[Group('ACMS-CORE-1331')]
    #[Group('ACMS-US-0107')]
    public function testSignedInUserStaysSignedInByAKeyOfOneUse(): void
    {
        $this->translate();
        $user = $this->record('+7 900 111-22-33');
        $this->signIn('89001112233', self::PASSWORD);
        $abroad = $this->browser('Abroad', '203.0.113.7');

        foreach ([1, 2] as $visit) {
            $key = $this->key(self::CABINET.self::PAGE, 'en');
            $abroad->request('GET', $key);
            self::assertTrue($abroad->getResponse()->isRedirect(self::ZONE.self::PAGE));
            $abroad->request('GET', self::ZONE.self::ACCOUNT);
            self::assertSame($user->getUserIdentifier(), $abroad->getResponse()->getContent());

            $this->client->request('GET', $this->key(self::ZONE.self::PAGE, 'ru', $abroad));
            self::assertResponseRedirects(self::CABINET.self::PAGE);
            self::assertCount(2, self::service(LoginRepository::class)->live($this->reread($user)), 'visit '.$visit.' takes the logins the browsers already have');
        }

        $stranger = $this->browser('Stranger', '203.0.113.8');
        $stranger->request('GET', $key);
        self::assertTrue($stranger->getResponse()->isRedirect(self::ZONE.self::PAGE), 'a used key opens the page to a guest');
        $stranger->request('GET', self::ZONE.self::ACCOUNT);
        self::assertTrue($stranger->getResponse()->isRedirect(self::ZONE.'/login'));
    }

    #[Group('ACMS-CORE-1330')]
    public function testKeyLivesForAMinuteAndLeadsOnlyToTheHostsOfTheSite(): void
    {
        $this->translate();
        $this->record('+7 900 111-22-33');
        $this->signIn('89001112233', self::PASSWORD);

        foreach (['https://evil.example/', self::ZONE.'@evil.example/', '//evil.example/', ''] as $foreign) {
            $this->client->request('GET', self::CABINET.'/zone?'.http_build_query([ZoneArrival::TARGET => $foreign]));
            self::assertResponseStatusCodeSame(404, $foreign);
        }

        $abroad = $this->browser('Abroad', '203.0.113.7');
        $key = $this->key(self::CABINET.self::PAGE, 'en');
        $abroad->request('GET', (string) preg_replace('/&'.ZoneArrival::TARGET.'=.*$/', '&'.ZoneArrival::TARGET.'='.rawurlencode('https://evil.example/'), $key));
        self::assertTrue($abroad->getResponse()->isRedirect('/'));

        $late = $this->browser('Late', '203.0.113.8');
        $key = $this->key(self::CABINET.self::PAGE, 'en');
        self::mockTime(now()->modify('+'.(ZoneArrival::LIFETIME + 1).' seconds'));
        $late->request('GET', $key);
        self::assertTrue($late->getResponse()->isRedirect(self::ZONE.self::PAGE));
        $late->request('GET', self::ZONE.self::ACCOUNT);
        self::assertTrue($late->getResponse()->isRedirect(self::ZONE.'/login'));
    }

    #[Group('ACMS-CORE-1318')]
    public function testAdministratorInARecordOfAUserTakesNoKeyOfIt(): void
    {
        $this->translate();
        $user = $this->record('+7 900 000-00-01');
        $admin = $this->record('+7 900 111-22-33')->setRole(Role::Admin);
        $this->em->flush();
        $this->client->loginUser($admin);
        $this->client->request('GET', self::CABINET.self::ACCOUNT.'?_switch_user='.$user->getUserIdentifier());
        $this->client->followRedirect();
        self::assertSame($user->getUserIdentifier(), $this->client->getResponse()->getContent());

        self::assertSame(['en' => self::ZONE.self::PAGE], $this->shown(self::CABINET.self::PAGE)['links']);
        $this->client->request('GET', self::CABINET.'/zone?'.http_build_query([ZoneArrival::TARGET => self::ZONE.self::PAGE]));
        self::assertResponseRedirects(self::ZONE.self::PAGE);
    }

    #[Group('ACMS-CORE-1317')]
    #[Group('ACMS-US-0107')]
    public function testZoneSpeaksItsLanguageToAUserWhoHasChosenNone(): void
    {
        $this->translate();
        $user = $this->record('+7 900 111-22-33');
        $this->client->loginUser($user);

        self::assertSame(['ru', 'en'], $this->spoken());

        $this->reread($user)->setLanguage('ru');
        $this->em->flush();
        self::assertSame(['ru', 'ru'], $this->spoken());
    }

    private function translate(): void
    {
        $this->configure([Language::NAME => 'ru', Field::key(Language::NAME, 'en') => 'en']);
    }

    /** @return array<string, array<string, string>> */
    private function shown(string $address, ?KernelBrowser $browser = null): array
    {
        $browser ??= $this->client;
        $browser->request('GET', $address);
        self::assertTrue($browser->getResponse()->isSuccessful(), $address);
        /** @var array<string, array<string, string>> $shown */
        $shown = json_decode((string) $browser->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);

        return $shown;
    }

    private function key(string $address, string $language, ?KernelBrowser $browser = null): string
    {
        $browser ??= $this->client;
        $browser->request('GET', $this->shown($address, $browser)['links'][$language] ?? self::fail('no link to '.$language));
        $key = (string) $browser->getResponse()->headers->get('Location');
        self::assertStringContainsString('/zone/enter?', $key);

        return $key;
    }

    /** @return list<string> */
    private function spoken(): array
    {
        $spoken = [];
        foreach ([self::CABINET, self::ZONE] as $host) {
            $this->client->request('GET', $host.self::PAGE);
            $spoken[] = $this->client->getRequest()->getLocale();
        }

        return $spoken;
    }
}

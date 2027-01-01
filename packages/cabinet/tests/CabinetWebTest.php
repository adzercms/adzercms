<?php

declare(strict_types=1);

namespace AdzerCMS\Cabinet\Tests;

use AdzerCMS\Cabinet\Tests\Fixture\Pager;
use AdzerCMS\Core\Account\Avatars;
use AdzerCMS\Core\Account\ContactKind;
use AdzerCMS\Core\Account\LoginNames;
use AdzerCMS\Core\Account\Theme;
use AdzerCMS\Core\Confirmation\Confirmations;
use AdzerCMS\Core\Entity\ConnectedService;
use AdzerCMS\Core\Module\Switches;
use AdzerCMS\Core\Repository\ConnectedServiceRepository;
use AdzerCMS\Core\Security\KeyedAddress;
use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\Browser;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\Delivery;
use AdzerCMS\Core\Tests\Login\Fixture\Latch\LatchService;
use AdzerCMS\Core\Tests\Notice\Fixture\Buzzer\BuzzerGateway;
use AdzerCMS\Core\Tests\Notice\Fixture\Relay\RelayGateway;
use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\Core\Tests\ServiceLogin;
use AdzerCMS\Core\Tests\Ui\Fixture\Desk;
use AdzerCMS\Core\Tests\Ui\Fixture\Threshold;
use AdzerCMS\Core\Ui\Back;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Field\FileFormField;
use Symfony\Component\DomCrawler\Form;
use Symfony\Component\DomCrawler\Link;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouterInterface;

use function Symfony\Component\Translation\t;

final class CabinetWebTest extends SchemaTestCase
{
    use Accounts;
    use Browser;
    use Configuration;
    use Delivery;
    use ServiceLogin;

    private const MOMENT = '2026-10-26 10:00:00';
    private const CONTACTS = '/profile?tab=contacts';
    private const SECURITY = '/profile?tab=security';
    private const LAPTOP = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/139.0.0.0 Safari/537.36';

    #[Group('ACMS-UI-0068')]
    public function testRootWithoutPublicHomeLeadsToCabinetHome(): void
    {
        $this->client->request('GET', '/');

        self::assertResponseRedirects('/cabinet');
    }

    #[Group('ACMS-CORE-1265')]
    public function testLinksOfLettersAreAddressesWithKey(): void
    {
        $links = array_filter(
            self::service(RouterInterface::class, 'router')->getRouteCollection()->all(),
            static fn (Route $route, string $name): bool => str_starts_with($name, 'cabinet_') && $route->hasRequirement('token'),
            \ARRAY_FILTER_USE_BOTH,
        );

        self::assertNotSame([], $links);
        self::assertSame([], array_keys(array_filter($links, static fn (Route $route): bool => true !== $route->getDefault(KeyedAddress::ROUTE))));
    }

    #[Group('ACMS-CORE-1082')]
    #[Group('ACMS-UI-0068')]
    public function testLoginWithoutInterruptedPageLeadsToCabinetHome(): void
    {
        $this->record('79990000012');
        $this->em->flush();

        $this->signIn('79990000012', self::PASSWORD);

        self::assertResponseRedirects('/cabinet');

        $threshold = self::service(Threshold::class);
        $threshold->asked = 0;
        $this->post('/notices/read');
        self::assertResponseRedirects();
        self::assertSame(0, $threshold->asked, 'a request without a login does not look for its target');
    }

    #[Group('ACMS-UI-0243')]
    #[Group('ACMS-US-0002')]
    public function testCabinetOfALeadingModuleOpensWhereTheModuleSays(): void
    {
        $threshold = self::service(Threshold::class);
        $threshold->leads = true;
        self::service(Desk::class)->open = true;
        $this->client->request('GET', '/');
        self::assertResponseRedirects('/cabinet/start');

        $user = $this->record('79990000012');
        $this->em->flush();
        $this->client->loginUser($user);
        $this->client->request('GET', '/cabinet/start');
        self::assertResponseRedirects('/cabinet', null, 'without a place of the module the entrance is the home');

        $threshold->place = ['route' => 'cabinet_profile', 'params' => ['tab' => 'contacts']];
        $this->client->request('GET', '/cabinet/start');
        self::assertResponseRedirects(self::CONTACTS);

        self::assertSame('/cabinet/start', $this->client->request('GET', '/profile')->filter('.header-logo')->attr('href'));
    }

    #[Group('ACMS-UI-0126')]
    #[Group('ACMS-US-0001')]
    public function testLoginServiceButtonTakesColorOfService(): void
    {
        $this->configure([LatchService::SETTINGS.Switches::ENABLED => '1', LatchService::SETTINGS.LatchService::CLIENT => 'latch-client']);

        $button = $this->client->request('GET', '/login')->filter('.oauth-buttons a[href="/login/latch"]');

        self::assertSame('--service: '.LatchService::COLOR, $button->attr('style'));
    }

    #[Group('ACMS-CORE-0125')]
    #[Group('ACMS-CORE-0174')]
    #[Group('ACMS-US-0002')]
    public function testLoginServiceIsConnectedAndUnlinkedInProfile(): void
    {
        $this->answerService();
        $this->configure([LatchService::SETTINGS.Switches::ENABLED => '1', LatchService::SETTINGS.LatchService::CLIENT => 'latch-client']);
        $user = $this->record('79990000010');
        $this->client->loginUser($user);
        self::assertCount(1, $this->client->request('GET', self::CONTACTS)->filter('a[href="/login/latch"]'), 'the profile connects the service');

        $state = $this->authorize('latch', LatchService::AUTHORIZE)['state'];
        $this->answers = [new JsonMockResponse(['access_token' => 'token']), new JsonMockResponse(['id' => 'p1', 'login' => 'ivan'])];
        $this->client->request('GET', '/login/latch/callback', ['code' => 'c1', 'state' => $state]);
        self::assertResponseRedirects(self::CONTACTS);

        $profile = $this->client->followRedirect();
        self::assertSame(self::phrase(t('core.login.connected', ['service' => t('Latch')])), self::toast($profile, 'success'));
        self::assertContains('ivan', $profile->filter('.value-row-value')->each(static fn (Crawler $value): string => trim($value->text())), 'the connection is named by its account');

        $this->client->submit($profile->selectButton(self::phrase('core.action.disconnect'))->form());
        self::assertResponseRedirects(self::CONTACTS);
        self::assertCount(1, $this->client->followRedirect()->filter('a[href="/login/latch"]'), 'the unlinked service is offered again');
        self::assertNull(self::service(ConnectedServiceRepository::class)->findOneBy(['user' => $user->getId(), 'service' => 'latch']));
    }

    #[Group('ACMS-CORE-0125')]
    #[Group('ACMS-US-0002')]
    public function testConnectionWithoutAccountNameIsShownAsConnected(): void
    {
        $this->configure([LatchService::SETTINGS.Switches::ENABLED => '1', LatchService::SETTINGS.LatchService::CLIENT => 'latch-client']);
        $user = $this->record('79990000010');
        $this->em->persist(new ConnectedService($user, 'latch', 'p1', null));
        $this->em->flush();
        $this->client->loginUser($user);

        $values = $this->client->request('GET', self::CONTACTS)->filter('.value-row-value')->each(static fn (Crawler $value): string => trim($value->text()));

        self::assertContains(self::phrase(t('core.login.connected', ['service' => t('Latch')])), $values);
    }

    #[Group('ACMS-CORE-0084')]
    #[Group('ACMS-US-0002')]
    public function testLastWayOfSigningInLeadsToPasswordChange(): void
    {
        $this->configure(self::MAIL + [LatchService::SETTINGS.Switches::ENABLED => '1', LatchService::SETTINGS.LatchService::CLIENT => 'latch-client']);
        $user = $this->record('79990000010', 'abonent@example.org')->setPassword(null);
        $this->em->persist(new ConnectedService($user, 'latch', 'p1', 'ivan'));
        $this->em->flush();
        $this->client->loginUser($user);

        $this->post('/profile/service/latch');
        self::assertResponseRedirects('/profile?tab=security');
        $security = $this->client->followRedirect();
        self::assertSame(self::phrase('core.login.last_way'), self::toast($security, 'error'));
        self::assertCount(1, $security->filter('form[action="/profile/password"]'), 'the refusal leads to the password change');
        self::assertNotNull(self::service(ConnectedServiceRepository::class)->findOneBy(['user' => $user->getId(), 'service' => 'latch']));
    }

    #[Group('ACMS-CORE-0088')]
    #[Group('ACMS-US-0002')]
    public function testRecordDeletedByItsUserIsLedFromServiceToRecovery(): void
    {
        $this->answerService();
        $this->configure([LatchService::SETTINGS.Switches::ENABLED => '1', LatchService::SETTINGS.LatchService::CLIENT => 'latch-client']);
        $this->record('79990000010')->delete();
        $this->em->flush();

        $state = $this->authorize('latch', LatchService::AUTHORIZE)['state'];
        $this->answers = [new JsonMockResponse(['access_token' => 'token']), new JsonMockResponse(['id' => 'p1', 'phone' => '79990000010'])];
        $this->client->request('GET', '/login/latch/callback', ['code' => 'c1', 'state' => $state]);

        self::assertResponseRedirects('/forgot');
        self::assertSame(self::phrase(t('core.account.deleted', [], 'security')), self::toast($this->client->followRedirect(), 'error'));
    }

    #[Group('ACMS-CORE-0065')]
    #[Group('ACMS-US-0002')]
    public function testUserKeepsOwnNameAndSeesContacts(): void
    {
        $user = $this->record('79990000010', 'abonent@example.org');
        $this->client->loginUser($user);

        $contacts = $this->client->request('GET', self::CONTACTS)->filter('.panel-content')->text();
        foreach (['+7 999 000-00-10', 'abonent@example.org'] as $value) {
            self::assertStringContainsString($value, $contacts);
        }
        $page = $this->client->request('GET', '/profile');
        self::assertSame(self::service(LoginNames::class)->of($user), trim($page->filter('.info-value')->first()->text()), 'the information names the login');

        $this->client->submit($page->selectButton(self::phrase('cabinet.profile.save'))->form(['last_name' => 'Petrov', 'first_name' => 'Ivan', 'middle_name' => 'Sergeevich']));

        self::assertResponseRedirects('/profile');
        $named = $this->reread($user);
        self::assertSame(['Petrov', 'Ivan', 'Sergeevich'], [$named->getLastName(), $named->getFirstName(), $named->getMiddleName()]);
    }

    #[Group('ACMS-CORE-1168')]
    #[Group('ACMS-US-0002')]
    public function testOwnPhotoReplacesAvatarAndRemovalLeavesLetter(): void
    {
        $user = $this->record('79990000010', 'abonent@example.org');
        $this->client->loginUser($user);
        $avatars = self::service(Avatars::class);
        $form = fn (): Crawler => $this->client->request('GET', '/profile')->filter('form[action="/profile/avatar"]');
        $send = function (UploadedFile $file) use ($form): void {
            $sent = $form()->form();
            $field = $sent['avatar'];
            \assert($field instanceof FileFormField);
            $field->upload($file->getPathname());
            $this->client->submit($sent);
        };

        self::assertCount(1, $form()->filter('.file-picture > input[type="file"][data-submit] ~ .avatar'), 'the avatar itself picks the photo and the choice sends the form');

        $send($this->picture('face.png'));
        $first = (string) $this->reread($user)->getAvatar();
        self::assertNotNull($avatars->path($first));
        self::assertSame('/avatars/'.$first, $this->client->followRedirect()->filter('.file-picture > img.avatar')->attr('src'));

        $send($this->picture('other.png'));
        $second = (string) $this->reread($user)->getAvatar();
        self::assertNotSame($first, $second);
        self::assertNull($avatars->path($first), 'a new photo removes the former file');

        $send($this->scratchFile('notes.txt', 'text'));
        self::assertSame($second, $this->reread($user)->getAvatar());
        self::assertStringContainsString('notes.txt', self::toast($this->client->followRedirect(), 'error'));

        $this->client->submit($form()->selectButton(self::phrase('cabinet.avatar.drop'))->form());
        self::assertNull($this->reread($user)->getAvatar());
        self::assertNull($avatars->path($second));
        self::assertSame('U', trim($this->client->followRedirect()->filter('.file-picture > .avatar')->text()), 'without a photo the avatar is the first letter of the login');
    }

    #[Group('ACMS-UI-0104')]
    public function testProfileCarriesFragmentsOfModulesUnderContacts(): void
    {
        $user = $this->record('79990000010');
        $this->client->loginUser($user);

        self::assertCount(1, $this->client->request('GET', self::CONTACTS)->filter('a[href="'.Pager::HREF.$user->getId().'"]'));
    }

    #[Group('ACMS-CORE-0168')]
    #[Group('ACMS-US-0002')]
    public function testProfileChoosesLanguageOfRecord(): void
    {
        $user = $this->record('79990000010', 'abonent@example.org');
        $this->client->loginUser($user);

        $this->client->submit($this->client->request('GET', '/profile?tab=general')->filter('form[action="/profile/language"] button[value="ru"]')->form());

        self::assertResponseRedirects();
        self::assertSame('ru', $this->reread($user)->getLanguage());
        $page = $this->client->followRedirect();
        self::assertSame('ru', $page->filter('html')->attr('lang'));
        self::assertStringContainsString(self::phrase('cabinet.language.title', [], 'ru'), $page->filter('.panel-content')->text());

        $this->post('/profile/language', ['language' => 'xx']);
        self::assertNotSame('', self::toast($this->client->followRedirect(), 'error'));
        self::assertSame('ru', $this->reread($user)->getLanguage());
    }

    #[Group('ACMS-UI-0038')]
    #[Group('ACMS-US-0002')]
    public function testThemeChoiceIsKeptByRecordOfUserAndCookieOfGuestWithoutSession(): void
    {
        $this->client->request('POST', '/profile/theme', ['theme' => Theme::Dark->value, Back::FIELD => '/login']);

        self::assertResponseRedirects('/login');
        self::assertSame([Theme::COOKIE], array_map(static fn (Cookie $cookie): string => $cookie->getName(), $this->client->getResponse()->headers->getCookies()));
        self::assertSame(Theme::Dark->value, $this->client->followRedirect()->filter('html')->attr('data-theme'));

        $user = $this->record('79990000010', 'abonent@example.org');
        $this->client->loginUser($user);
        $this->client->request('POST', '/profile/theme', ['theme' => Theme::Light->value, Back::FIELD => '/profile']);

        self::assertSame(Theme::Light, $this->reread($user)->getTheme());
        $page = $this->client->followRedirect();
        self::assertSame(Theme::Light->value, $page->filter('html')->attr('data-theme'), 'the record of the user outweighs the cookie');
        $offered = static fn (Crawler $page): array => $page->filter('.panel-header .theme-switch button')->extract(['value']);
        self::assertSame([Theme::Dark->value], $offered($page), 'a press leads to the other theme');

        $this->client->submit($page->filter('.panel-header .theme-switch button')->form());

        self::assertSame(Theme::Dark, $this->reread($user)->getTheme());
        self::assertSame([Theme::Light->value], $offered($this->client->followRedirect()));

        $this->client->request('POST', '/profile/theme', ['theme' => Theme::System->value, Back::FIELD => '/profile']);

        self::assertSame(Theme::System, $this->reread($user)->getTheme());
        $page = $this->client->followRedirect();
        self::assertSame(Theme::System->value, $page->filter('html')->attr('data-theme'));
        self::assertSame([Theme::Dark->value, Theme::Light->value], $offered($page), 'the browser shows the button of its own theme');
    }

    #[Group('ACMS-US-0002')]
    public function testProfileKeepsItsSectionsOnTabs(): void
    {
        $this->configure(self::MAIL);
        $this->client->loginUser($this->record('79990000010', 'abonent@example.org'));

        $sections = [
            'account' => ['form[action="/profile/name"]'],
            'contacts' => ['form[action="/profile/contact"]'],
            'security' => ['form[action="/profile/password"]'],
            'notices' => ['form[action="/profile/notices"]'],
            'general' => ['form[action="/profile/language"]', 'form[action="/profile/theme"]'],
        ];
        $forms = array_merge(...array_values($sections));

        $account = $this->client->request('GET', '/profile');
        self::assertSame(
            array_map(static fn (string $tab): string => self::phrase('cabinet.profile.tab.'.$tab), array_keys($sections)),
            $account->filter('.tabs .tab')->each(static fn (Crawler $tab): string => trim($tab->text())),
        );

        foreach ($sections as $tab => $own) {
            $page = 'account' === $tab ? $account : $this->client->request('GET', '/profile?tab='.$tab);
            $found = array_filter($forms, static fn (string $form): bool => $page->filter('.panel-content '.$form)->count() > 0);
            self::assertSame($own, array_values($found), \sprintf('the %s tab carries its own sections only', $tab));
        }
    }

    #[Group('ACMS-CORE-0090')]
    #[Group('ACMS-CORE-0096')]
    #[Group('ACMS-US-0002')]
    public function testMailOfRecordWithoutOneWaitsForOwnershipOfNewOne(): void
    {
        $this->configure(self::MAIL);
        $user = $this->record('79990000010');
        $this->client->loginUser($user);

        $this->client->submit($this->contactForm(ContactKind::Email, 'fresh@example.org'));

        self::assertResponseRedirects(self::CONTACTS);
        self::assertNull($this->reread($user)->getEmail(), 'the record has no mail until it is confirmed');
        self::assertSame('fresh@example.org', $this->letter()->getTo()[0]->getAddress());
        $link = self::link('#/contact/[0-9a-f]{64}#', $this->letterText());

        $this->client->request('GET', str_replace('/contact/', '/password/', $link));
        self::assertResponseRedirects('/login', null, 'the contact link does not change the password');

        $this->client->request('GET', $link);
        self::assertResponseRedirects(self::CONTACTS);
        self::assertSame('fresh@example.org', $this->reread($user)->getEmail());
    }

    #[Group('ACMS-CORE-1085')]
    #[Group('ACMS-US-0002')]
    public function testMailChangeTakesConsentOfFormerAddressFirst(): void
    {
        $this->configure(self::MAIL);
        $user = $this->record('79990000010', 'abonent@example.org');
        $this->client->loginUser($user);

        $this->client->submit($this->contactForm(ContactKind::Email, 'fresh@example.org'));
        self::assertEmailCount(0, null, 'the change asks the way of proof first');

        $ways = $this->client->followRedirect();
        self::assertCount(0, $ways->filter('form[action="/profile/email/phone"]'), 'without a reachable phone there is no code way');
        $this->client->submit($ways->filter('form[action="/profile/email/former"]')->form());

        self::assertSame('abonent@example.org', $this->letter()->getTo()[0]->getAddress(), 'the former address agrees first');
        $release = self::link('#/contact/release/[0-9a-f]{64}#', $this->letterText());

        $page = $this->client->request('GET', $release);
        self::assertEmailCount(0, null, 'opening the consent link sends nothing');
        $this->client->submit($page->selectButton(self::phrase('cabinet.release.agree'))->form());

        self::assertSame('fresh@example.org', $this->letter()->getTo()[0]->getAddress(), 'then the new address confirms');
        self::assertSame('abonent@example.org', $this->reread($user)->getEmail());

        $this->client->request('GET', self::link('#/contact/[0-9a-f]{64}#', $this->letterText()));
        self::assertSame('fresh@example.org', $this->reread($user)->getEmail());

        $this->client->request('GET', $release);
        self::assertResponseRedirects('/login', null, 'the consent link works once');
    }

    #[Group('ACMS-CORE-1085')]
    #[Group('ACMS-US-0002')]
    public function testUndeliverableMailIsNotAskedForConsent(): void
    {
        $this->configure(self::MAIL);
        $user = $this->record('79990000010', 'abonent@example.org')->markUndeliverable('550 5.1.1 User unknown');
        $this->em->flush();
        $this->client->loginUser($user);

        $this->client->submit($this->contactForm(ContactKind::Email, 'fresh@example.org'));
        self::assertCount(0, $this->client->followRedirect()->filter('form[action="/profile/email/former"]'), 'the undeliverable mail is not offered for consent');

        $this->post('/profile/email/former', ['contact' => 'fresh@example.org']);
        self::assertEmailCount(0, null, 'the undeliverable mail gets no consent link');
    }

    #[Group('ACMS-CORE-1010')]
    #[Group('ACMS-US-0002')]
    public function testUndeliverableMailIsVerifiedByLinkToIt(): void
    {
        self::service(Desk::class)->open = true;
        $this->configure(self::MAIL);
        $user = $this->record('79990000010', 'abonent@example.org')->markUndeliverable('550 5.1.1 User unknown');
        $this->em->flush();
        $this->client->loginUser($user);

        self::assertSame(self::CONTACTS, $this->client->request('GET', '/cabinet')->filter('.flash-error a')->attr('href'), 'the home asks to change the mail in the profile');
        $cell = $this->client->request('GET', self::CONTACTS)->filter('.value-row')->reduce(static fn (Crawler $field): bool => str_contains($field->text(), 'abonent@example.org'));
        self::assertStringContainsString('550 5.1.1 User unknown', $cell->text(), 'the mail cell names the bounce');

        $this->client->submit($cell->filter('form[action="/profile/email/verify"]')->form());
        self::assertSame('abonent@example.org', $this->letter()->getTo()[0]->getAddress(), 'the check goes to the undeliverable mail');
        $page = $this->client->request('GET', self::link('#/contact/verify/[0-9a-f]{64}#', $this->letterText()));
        self::assertNotNull($this->reread($user)->getUndeliverableAt(), 'opening the link keeps the mark');

        $this->client->submit($page->selectButton(self::phrase('cabinet.verify.agree'))->form());
        self::assertNull($this->reread($user)->getUndeliverableAt());
        self::assertCount(0, $this->client->request('GET', '/cabinet')->filter('.flash-error'), 'the home asks no more');
    }

    #[Group('ACMS-CORE-1085')]
    #[Group('ACMS-US-0002')]
    public function testMailChangeIsAgreedByCodeOnThePhoneOfTheRecord(): void
    {
        $this->configure(self::MAIL + self::RELAY);
        $user = $this->record('79990000010', 'abonent@example.org');
        $this->client->loginUser($user);

        $this->client->submit($this->contactForm(ContactKind::Email, 'fresh@example.org'));
        $this->client->submit($this->client->followRedirect()->filter('form[action="/profile/email/phone"]')->form());
        $code = self::code($this->texted());

        $this->client->submit($this->client->followRedirect()->selectButton(self::phrase('cabinet.contact.confirm'))->form(['code' => $code]));

        self::assertSame('fresh@example.org', $this->letter()->getTo()[0]->getAddress(), 'the code stands for the consent of the former address');
        self::assertSame('abonent@example.org', $this->reread($user)->getEmail());

        $this->client->request('GET', self::link('#/contact/[0-9a-f]{64}#', $this->letterText()));
        self::assertSame('fresh@example.org', $this->reread($user)->getEmail());
    }

    #[Group('ACMS-CORE-0985')]
    #[Group('ACMS-CORE-1355')]
    #[Group('ACMS-US-0002')]
    public function testMailChangeIsAgreedBySigningInWithTheConnectedService(): void
    {
        $this->answerService();
        $this->configure(self::MAIL + [LatchService::SETTINGS.Switches::ENABLED => '1', LatchService::SETTINGS.LatchService::CLIENT => 'latch-client']);
        $user = $this->record('79990000010', 'abonent@example.org');
        $this->em->persist(new ConnectedService($user, 'latch', 'p1', 'ivan'));
        $this->em->flush();
        $this->client->loginUser($user);

        $this->client->submit($this->contactForm(ContactKind::Email, 'fresh@example.org'));
        $way = $this->client->followRedirect()->selectLink(self::phrase('cabinet.email.enter'))->link();

        $this->client->request('GET', str_replace('fresh', 'foreign', $way->getUri()));
        self::assertSame('cabinet.contact.link', $this->flashed('error', '/profile/email?contact=foreign@example.org')->getMessage(), 'the link stands only for the contact it is drawn for');

        $this->answers = [new JsonMockResponse(['access_token' => 'token']), new JsonMockResponse(['id' => 'p2'])];
        $this->signInBy($way);
        self::assertSame('cabinet.email.stranger', $this->flashed('error', '/profile/email?contact=fresh@example.org')->getMessage());
        self::assertEmailCount(0);

        $this->answers = [new JsonMockResponse(['access_token' => 'token']), new JsonMockResponse(['id' => 'p1'])];
        $this->signInBy($way);
        self::assertResponseRedirects(self::CONTACTS);

        self::assertSame('fresh@example.org', $this->letter()->getTo()[0]->getAddress(), 'the connected profile stands for the consent of the former address');
        $this->client->request('GET', self::link('#/contact/[0-9a-f]{64}#', $this->letterText()));
        self::assertSame('fresh@example.org', $this->reread($user)->getEmail());
    }

    #[Group('ACMS-CORE-0986')]
    #[Group('ACMS-US-0002')]
    public function testMailChangeByPasswordTakesEffectAfterTheDelay(): void
    {
        $clock = self::mockTime(self::MOMENT);
        $this->configure(self::MAIL);
        $user = $this->record('79990000010', 'abonent@example.org');
        $this->client->loginUser($user);

        $this->delayMail('wrong-password');
        self::assertSame('cabinet.email.denied', $this->flashed('error', '/profile/email?contact=fresh@example.org')->getMessage());
        self::assertEmailCount(0);

        $this->delayMail(self::PASSWORD);
        $this->client->request('GET', self::link('#/contact/[0-9a-f]{64}#', $this->letterText()));
        self::assertSame('abonent@example.org', $this->letter()->getTo()[0]->getAddress(), 'the former address hears of the coming change');
        self::assertSame('abonent@example.org', $this->reread($user)->getEmail());
        self::assertStringContainsString('fresh@example.org', $this->client->followRedirect()->filter('.value-row .badge-warning')->text(), 'the mail cell names the coming change');

        $sweep = self::command('adzercms:sweep');
        $sweep->execute([]);
        self::assertStringContainsString('mail changes applied: 0', $sweep->getDisplay());

        $clock->sleep(self::service(Confirmations::class)->emailDelayMinutes() * 60);
        $sweep->execute([]);
        self::assertStringContainsString('mail changes applied: 1', $sweep->getDisplay());
        self::assertSame('fresh@example.org', $this->reread($user)->getEmail());
    }

    #[Group('ACMS-CORE-0987')]
    #[Group('ACMS-US-0002')]
    public function testFormerAddressCancelsTheDelayedMailChange(): void
    {
        $clock = self::mockTime(self::MOMENT);
        $this->configure(self::MAIL);
        $user = $this->record('79990000010', 'abonent@example.org');
        $this->client->loginUser($user);

        $this->delayMail(self::PASSWORD);
        $this->client->request('GET', self::link('#/contact/[0-9a-f]{64}#', $this->letterText()));
        $revert = self::link('#/contact/revert/[0-9a-f]{64}#', $this->letterText());
        $this->client->submit($this->client->request('GET', $revert)->selectButton(self::phrase('cabinet.revert.agree'))->form());

        $clock->sleep(self::service(Confirmations::class)->emailDelayMinutes() * 60);
        $sweep = self::command('adzercms:sweep');
        $sweep->execute([]);
        self::assertStringContainsString('mail changes applied: 0', $sweep->getDisplay());
        self::assertSame('abonent@example.org', $this->reread($user)->getEmail());
    }

    #[Group('ACMS-CORE-0987')]
    #[Group('ACMS-US-0002')]
    public function testFormerAddressCancelsTheAppliedMailChange(): void
    {
        $this->configure(self::MAIL + self::RELAY);
        $user = $this->record('79990000010', 'abonent@example.org');
        $this->client->loginUser($user);

        $this->client->submit($this->contactForm(ContactKind::Email, 'fresh@example.org'));
        $this->client->submit($this->client->followRedirect()->filter('form[action="/profile/email/phone"]')->form());
        $this->client->submit($this->client->followRedirect()->selectButton(self::phrase('cabinet.contact.confirm'))->form(['code' => self::code($this->texted())]));
        $this->client->request('GET', self::link('#/contact/[0-9a-f]{64}#', $this->letterText()));

        self::assertSame('abonent@example.org', $this->letter()->getTo()[0]->getAddress(), 'the former address hears of the change');
        $revert = self::link('#/contact/revert/[0-9a-f]{64}#', $this->letterText());

        $page = $this->client->request('GET', $revert);
        self::assertSame('fresh@example.org', $this->reread($user)->getEmail(), 'opening the link changes nothing');
        $this->client->submit($page->selectButton(self::phrase('cabinet.revert.agree'))->form());

        self::assertSame('abonent@example.org', $this->reread($user)->getEmail());
        $this->client->request('GET', $revert);
        self::assertResponseRedirects('/login', null, 'the cancel link works once');
    }

    #[Group('ACMS-CORE-0091')]
    #[Group('ACMS-CORE-0096')]
    #[Group('ACMS-US-0002')]
    public function testPhoneIsTakenByCodeSentToIt(): void
    {
        $this->configure(self::RELAY);
        $user = $this->record('79990000010');
        $user->setPhone(null);
        $this->em->flush();
        $this->client->loginUser($user);

        $this->client->submit($this->contactForm(ContactKind::Phone, '+7 (999) 000-11-22'));
        $awaiting = $this->client->followRedirect();
        self::assertNull($this->reread($user)->getPhone());

        $this->client->submit($awaiting->selectButton(self::phrase('cabinet.contact.confirm'))->form(['code' => '000000']));
        self::assertSame(self::phrase('cabinet.contact.code'), self::toast($this->client->followRedirect(), 'error'));

        $this->client->submit($this->client->request('GET', self::CONTACTS)->selectButton(self::phrase('cabinet.contact.confirm'))->form(['code' => self::code($this->texted())]));

        self::assertResponseRedirects(self::CONTACTS);
        self::assertSame('79990001122', $this->reread($user)->getPhone());
    }

    #[Group('ACMS-US-0002')]
    public function testAwaitedPhoneChangeIsCancelled(): void
    {
        $this->configure(self::RELAY);
        $user = $this->record('79990000010');
        $this->client->loginUser($user);

        $this->client->submit($this->contactForm(ContactKind::Phone, '+7 (999) 000-11-22'));
        $code = self::code($this->texted());
        $this->client->submit($this->client->followRedirect()->filter('#contact-cancel')->form());

        $page = $this->client->followRedirect();
        self::assertSame(self::phrase('cabinet.contact.cancelled'), self::toast($page, 'success'));
        self::assertCount(0, $page->filter('input[name="code"]'));

        $this->post('/profile/contact/code', ['code' => $code]);
        self::assertSame('79990000010', $this->reread($user)->getPhone(), 'the cancelled code changes nothing');
    }

    #[Group('ACMS-CORE-0098')]
    #[Group('ACMS-US-0002')]
    public function testProfileTakesOnlyReachableContactKind(): void
    {
        $this->configure(self::MAIL);
        $user = $this->record('79990000010');
        $user->setPhone(null);
        $this->em->flush();
        $this->client->loginUser($user);

        $page = $this->client->request('GET', self::CONTACTS);
        self::assertCount(1, $page->filter('form[action="/profile/contact"]'), 'only the reachable kind is changed');
        self::assertCount(1, $page->filter('form[action="/profile/contact"] input[type="email"]'));

        $this->post('/profile/contact', ['contact' => '+7 (999) 000-11-22']);
        self::assertSame(self::phrase('cabinet.contact.unreachable'), self::toast($this->client->followRedirect(), 'error'));
        self::assertNull($this->reread($user)->getPhone());
    }

    #[Group('ACMS-CORE-0068')]
    #[Group('ACMS-CORE-0096')]
    #[Group('ACMS-US-0002')]
    public function testContactTakenByAnotherUserIsRefused(): void
    {
        $this->configure(self::MAIL);
        $this->record('79990000011', 'taken@example.org');
        $this->client->loginUser($this->record('79990000010'));

        $this->client->submit($this->contactForm(ContactKind::Email, 'taken@example.org'));

        self::assertEmailCount(0);
        self::assertSame(self::phrase('cabinet.contact.taken'), self::toast($this->client->followRedirect(), 'error'));
    }

    #[Group('ACMS-CORE-0090')]
    #[Group('ACMS-CORE-0092')]
    #[Group('ACMS-CORE-0163')]
    #[Group('ACMS-US-0002')]
    public function testPasswordChangeGoesThroughMailedLink(): void
    {
        $this->configure(self::MAIL);
        $user = $this->record('79990000010', 'abonent@example.org');
        $this->client->loginUser($user);
        $hasher = self::service(UserPasswordHasherInterface::class);

        $this->client->submit($this->client->request('GET', '/profile?tab=security')->selectButton(self::phrase('cabinet.password.change'))->form());

        self::assertResponseRedirects('/profile?tab=security');
        self::assertSame('abonent@example.org', $this->letter()->getTo()[0]->getAddress());
        $link = self::link('#/password/[0-9a-f]{64}#', $this->letterText());
        self::assertCount(1, (new Crawler((string) $this->letter()->getHtmlBody()))->filter(\sprintf('a.button[href$="%s"]', $link)), 'the button of the letter leads by the link');

        $this->client->submit($this->client->request('GET', $link)->selectButton(self::phrase('core.action.save'))->form(['password' => 'renewed-password', 'repeat' => 'another-password']));
        self::assertSame(self::phrase('cabinet.register.mismatch'), trim($this->client->getCrawler()->filter('.flash-error')->text()));
        self::assertTrue($hasher->isPasswordValid($this->reread($user), self::PASSWORD));

        $this->client->submit($this->client->request('GET', $link)->selectButton(self::phrase('core.action.save'))->form(['password' => 'renewed-password', 'repeat' => 'renewed-password']));
        self::assertResponseRedirects('/login');
        self::assertTrue($hasher->isPasswordValid($this->reread($user), 'renewed-password'));

        $this->client->request('GET', $link);
        self::assertResponseRedirects('/login', null, 'the link works once');
    }

    #[Group('ACMS-CORE-0093')]
    #[Group('ACMS-US-0002')]
    public function testContactCodeAndPasswordLinkWaitForPause(): void
    {
        $this->configure(self::MAIL + self::RELAY);
        $user = $this->record('79990000010', 'abonent@example.org');
        $user->setPhone(null);
        $this->em->flush();
        $this->client->loginUser($user);

        $this->post('/profile/contact', ['contact' => '+7 (999) 000-11-22']);
        self::assertSame(self::phrase('cabinet.contact.sent', ['contact' => '+7 (999) 000-11-22']), self::toast($this->client->followRedirect(), 'success'));
        $this->post('/profile/contact', ['contact' => '+7 (999) 000-11-33']);
        self::assertSame(self::phrase('core.confirmation.too_often'), self::toast($this->client->followRedirect(), 'error'));
        self::assertCount(1, self::service(RelayGateway::class)->sent, 'the second code waits for the pause');

        $this->post('/profile/password');
        self::assertEmailCount(1);
        $this->post('/profile/password');
        self::assertEmailCount(0, null, 'the second link waits for the pause');
        self::assertSame(self::phrase('core.confirmation.too_often'), self::toast($this->client->followRedirect(), 'error'));
    }

    #[Group('ACMS-CORE-0923')]
    #[Group('ACMS-CORE-1232')]
    #[Group('ACMS-US-0002')]
    public function testEndedLoginStaysInTheListAfterLiveOnes(): void
    {
        $this->record('79990000010');
        foreach (['91.78.1.2', '91.78.1.3', '91.78.1.4'] as $address) {
            $this->signIn('79990000010', self::PASSWORD, $this->browser(self::LAPTOP, $address));
        }
        $this->signIn('79990000010', self::PASSWORD);
        $status = self::phrase('core.column.status');
        $live = self::phrase('core.state.active');
        $ended = self::phrase('core.login_state.ended');

        $row = $this->client->request('GET', self::SECURITY)->filter('#rows tbody tr')
            ->reduce(static fn (Crawler $line): bool => str_contains($line->text(), '91.78.1.3'));
        $this->client->submit($row->filter('form')->form());
        self::assertSame(self::phrase('cabinet.sessions.ended'), self::toast($this->client->followRedirect(), 'success'));

        $list = $this->client->request('GET', self::SECURITY);
        self::assertStringContainsString(self::phrase('cabinet.sessions.this'), $list->filter('#rows tbody tr')->first()->text(), 'the login of the request goes first');
        self::assertSame([$live, $live, $live, $ended], $list->filter('#rows tbody td:nth-child(4)')->each(static fn (Crawler $cell): string => trim($cell->text())));
        self::assertCount(2, $list->filter('#rows tbody form'), 'only other live logins can be ended');
        self::assertSame($ended, trim(self::cell($list, '91.78.1.3', $status)->text()));

        $this->client->submit($list->filter('#rows form[action="/profile/sessions"]')->form());
        $list = $this->client->request('GET', self::SECURITY.'&state=1');
        self::assertCount(1, $list->filter('#rows tbody tr'), 'only the login of the request stays live');
        self::assertCount(0, $list->filter('#rows form[action="/profile/sessions"]'), 'there are no others to end');
        self::assertCount(1, $this->client->request('GET', self::SECURITY.'&q=91.78.1.4')->filter('#rows tbody tr'));
    }

    #[Group('ACMS-UI-0029')]
    #[Group('ACMS-US-0002')]
    public function testPasswordChangeWithoutMailIsUnavailableWithReason(): void
    {
        $this->configure(self::MAIL);
        $this->client->loginUser($this->record('79990000010'));

        $security = $this->client->request('GET', '/profile?tab=security');
        $reason = $security->filter('.flash-error');

        self::assertSame(self::phrase('cabinet.password.no_mail'), trim($reason->text()));
        self::assertSame(self::CONTACTS, $reason->filter('a')->attr('href'), 'the reason leads to the fix');
        self::assertCount(0, $security->filter('form[action="/profile/password"]'));
        self::assertNotNull($security->selectButton(self::phrase('cabinet.password.change'))->attr('disabled'), 'the change button is unavailable');
    }

    #[Group('ACMS-CORE-0121')]
    #[Group('ACMS-US-0002')]
    public function testProfileHandsChannelsOverToUser(): void
    {
        $this->configure(self::MAIL + self::RELAY);
        $user = $this->record('79990000010', 'abonent@example.org');
        $user->setPhone(null);
        $this->em->flush();
        $this->client->loginUser($user);
        $mail = ContactKind::Email->channel();

        $page = $this->client->request('GET', '/profile?tab=notices');
        self::assertSame([$mail], $page->filter('.checkbox-item input:not([disabled])')->each(static fn (Crawler $box): string => (string) $box->attr('value')), 'a channel without recipient is not offered to mark');
        self::assertStringContainsString(self::phrase('core.channel.missing_sms'), $page->filter('.checkbox-list')->text());

        $this->post('/profile/notices');
        self::assertResponseRedirects('/profile?tab=notices');
        self::assertFalse($this->reread($user)->hears($mail), 'the cleared mark mutes the channel');

        $this->post('/profile/notices', ['channels' => [$mail]]);
        self::assertTrue($this->reread($user)->hears($mail));
    }

    #[Group('ACMS-CORE-0123')]
    #[Group('ACMS-CORE-0124')]
    #[Group('ACMS-US-0002')]
    public function testCodeOfTheProfileConnectsTheBotWhoseServiceHasAnotherName(): void
    {
        $this->configure([BuzzerGateway::SETTINGS.Switches::ENABLED => '1', BuzzerGateway::SETTINGS.BuzzerGateway::TOKEN => 'buzzer-token']);
        $user = $this->record('79990000010');
        $this->client->loginUser($user);

        $this->post('/profile/bot/buzzer');
        $code = basename((string) $this->client->getResponse()->headers->get('Location'));
        $this->client->request('POST', '/webhook/bot/buzzer', content: json_encode(['text' => $code, 'sender' => '42'], \JSON_THROW_ON_ERROR));

        $linked = self::service(ConnectedServiceRepository::class)->of($user)[BuzzerGateway::SERVICE] ?? self::fail('the bot is not connected');
        self::assertSame('42', $linked->getProfile());
    }

    private function contactForm(ContactKind $kind, string $contact): Form
    {
        $type = ContactKind::Phone === $kind ? 'tel' : 'email';
        $form = $this->client->request('GET', self::CONTACTS)->filter('form[action="/profile/contact"]')
            ->reduce(static fn (Crawler $form): bool => 1 === $form->filter(\sprintf('input[type="%s"]', $type))->count());

        return 0 === $form->count() ? self::fail(\sprintf('the profile offers no change of %s', $kind->value)) : $form->form(['contact' => $contact]);
    }

    private function delayMail(string $password): void
    {
        $this->client->submit($this->contactForm(ContactKind::Email, 'fresh@example.org'));
        $this->client->submit($this->client->followRedirect()->filter('form#email-password')->form(['password' => $password]));
    }

    private function signInBy(Link $way): void
    {
        $this->client->click($way);

        $this->client->request('GET', '/login/latch/callback', ['code' => 'c1', 'state' => $this->authorized(LatchService::AUTHORIZE)['state'] ?? '']);
    }

    private static function link(string $pattern, string $text): string
    {
        return 1 === preg_match($pattern, $text, $match) ? $match[0] : self::fail('the message carries no link');
    }
}

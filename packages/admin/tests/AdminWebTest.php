<?php

declare(strict_types=1);

namespace AdzerCMS\Admin\Tests;

use AdzerCMS\Admin\Tests\Fixture\Branches;
use AdzerCMS\Contracts\Account\Newcomer;
use AdzerCMS\Contracts\Captcha\Key;
use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Contracts\Setting\Page;
use AdzerCMS\Contracts\Ui\Scheme;
use AdzerCMS\Core\Account\Avatars;
use AdzerCMS\Core\Account\ConsentKind;
use AdzerCMS\Core\Account\Password;
use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Account\Status;
use AdzerCMS\Core\Account\Theme;
use AdzerCMS\Core\Confirmation\Kind;
use AdzerCMS\Core\Confirmation\Purpose;
use AdzerCMS\Core\Entity\Confirmation;
use AdzerCMS\Core\Entity\ConnectedService;
use AdzerCMS\Core\Entity\Consent;
use AdzerCMS\Core\Entity\Login;
use AdzerCMS\Core\Entity\Notice;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Notice\MailChannel;
use AdzerCMS\Core\Notice\QuietHours;
use AdzerCMS\Core\Repository\UserRepository;
use AdzerCMS\Core\Seo\Indexing;
use AdzerCMS\Core\Setting\Brand;
use AdzerCMS\Core\Setting\Catalog;
use AdzerCMS\Core\Setting\Language;
use AdzerCMS\Core\Setting\Settings;
use AdzerCMS\Core\Setting\Toggle;
use AdzerCMS\Core\Tests\Account\Fixture\OpenPolicy;
use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\Browser;
use AdzerCMS\Core\Tests\Captcha\Fixture\Ward\WardCaptcha;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\Delivery;
use AdzerCMS\Core\Tests\HttpAnswers;
use AdzerCMS\Core\Tests\Pictures;
use AdzerCMS\Core\Tests\Queries;
use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\Core\Tests\Ui\Fixture\Ledger;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Translation\TranslatableMessage;

final class AdminWebTest extends SchemaTestCase
{
    use Accounts;
    use Browser;
    use Configuration;
    use Delivery;
    use Pictures;
    use Queries;

    private const SETTINGS = '/admin/settings/';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->record('79990000001')->setRole(Role::Admin);
        $this->em->flush();
    }

    #[Group('ACMS-UI-0156')]
    #[Group('ACMS-UI-0066')]
    public function testMenuNestsSubmenuOfSectionUnderItsItemAndOperatorHasNoBottomPanel(): void
    {
        $this->client->loginUser($this->admin);
        $page = $this->client->request('GET', '/admin/settings');
        $texts = static fn (Crawler $items): array => $items->each(static fn (Crawler $item): string => trim($item->text()));

        self::assertNotSame([], $texts($page->filter('.subnav-layout > .subnav .subnav-item')));
        self::assertSame(
            $texts($page->filter('.subnav-layout > .subnav .subnav-item')),
            $texts($page->filter('.panel-sidebar .nav-item.active + .nav-submenu .subnav-item')),
            'the submenu of the section goes nested under its menu item',
        );
        self::assertCount(0, $page->filter('.bottom-nav'), 'the operator has no bottom panel');
        self::assertStringNotContainsString('bottom-nav-shown', (string) $page->filter('html')->attr('class'));
    }

    #[Group('ACMS-CORE-1382')]
    #[Group('ACMS-CORE-1383')]
    #[Group('ACMS-US-0004')]
    public function testSearchOfSettingsLeadsToTheFieldOnThePageOfItsBlock(): void
    {
        $this->client->loginUser($this->admin);
        $found = fn (string $term): array => $this->client->request('GET', self::SETTINGS.'search?q='.urlencode($term))->filter('a')->extract(['href']);
        $server = self::SETTINGS.Page::Mail->value.'/server';

        self::assertSame([$server.'#setting-'.MailChannel::HOST], $found(mb_strtoupper(self::phrase('core.setting.mail_host'))));
        self::assertContains($server.'#setting-'.MailChannel::ACCOUNT, $found(self::phrase('core.setting.mail_password')), 'a credential is opened by the row of its dialog');
        self::assertContains($server, $found(self::phrase('core.setting.section.mail')), 'a block is found by its name');
        self::assertSame([], $found('  '));

        $page = $this->client->request('GET', $server);
        self::assertCount(1, $page->filter(\sprintf('form [name="value[%s]"]', MailChannel::HOST)));
        self::assertCount(0, $page->filter(\sprintf('form [name="value[%s]"], form [name="value[%s]"]', MailChannel::BOUNCE_HOST, QuietHours::FROM)), 'a block has its own fields only');
        self::assertSame([$server], $page->filter('.subnav-layout .subnav-item.active')->extract(['href']));
    }

    #[Group('ACMS-UI-0186')]
    public function testLogoLeadsToStartOfAreaOfPage(): void
    {
        $this->client->loginUser($this->admin);

        self::assertSame('/admin', $this->client->request('GET', '/admin/users')->filter('.header-logo')->attr('href'), 'a section of the admin leads to its dashboard');
        self::assertSame('/cabinet', $this->client->request('GET', '/profile')->filter('.header-logo')->attr('href'), 'a cabinet page leads to the cabinet home');
    }

    #[Group('ACMS-CORE-0086')]
    #[Group('ACMS-UI-0004')]
    #[Group('ACMS-UI-0254')]
    #[Group('ACMS-UI-0293')]
    #[Group('ACMS-US-0003')]
    public function testOperatorEntersCabinetOfServedRecordOnlyAndComesBack(): void
    {
        $served = $this->record('79990000010');
        $stopped = $this->record('79990000011')->setStatus(Status::Stopped);
        $colleague = $this->record('79990000012')->setRole(Role::Admin);
        $this->em->flush();
        $this->client->loginUser($this->admin);

        self::assertCount(1, $this->switchLinks($served));
        self::assertCount(0, $this->switchLinks($stopped), 'the record out of service is not offered');
        self::assertCount(0, $this->switchLinks($colleague), 'another administrator is not offered');

        $under = $this->arrive('/?_switch_user='.$served->getId());

        self::assertStringContainsString((string) $served->getId(), $under->filter('.impersonate-bar')->text());
        self::assertStringContainsString('impersonating', (string) $under->filter('html')->attr('class'));
        self::assertCount(0, $under->filter('.nav-section-admin'), 'under another record there are no administrative sections');

        $back = $this->arrive('/admin/users');

        self::assertSame('/admin/users', $this->client->getRequest()->getPathInfo(), 'the operator returns to the own record and opens the asked page');
        self::assertCount(0, $back->filter('.impersonate-bar'));
        self::assertNotCount(0, $back->filter('.nav-section-admin .nav-item'), 'the side menu takes the administrative sections');
        self::assertCount(1, $back->filter('.nav-section-admin .nav-item.active'));
        self::assertSame([[], [self::phrase('core.menu.record')]], array_map(static fn (Crawler $page): array => $page->filter('.nav-section-title')->each(static fn (Crawler $title): string => $title->text()), [$under, $back]), 'only the operator has two areas to tell apart');
        self::assertCount(1, $back->filter('.sidebar-nav .nav-search'));

        foreach ([$stopped, $colleague] as $refused) {
            $this->client->request('GET', '/?_switch_user='.$refused->getId());
            self::assertResponseRedirects('/');
            self::assertCount(0, $this->client->followRedirect()->filter('.impersonate-bar'));
        }
    }

    #[Group('ACMS-CORE-0183')]
    #[Group('ACMS-CORE-0086')]
    #[Group('ACMS-US-0003')]
    public function testClosedPagesSendGuestToLoginAndUserHome(): void
    {
        $paths = [];
        foreach (self::service(RouterInterface::class, 'router')->getRouteCollection() as $route) {
            $methods = $route->getMethods();
            if (str_starts_with($route->getPath(), '/admin') && [] === $route->compile()->getPathVariables() && ([] === $methods || \in_array('GET', $methods, true))) {
                $paths[] = $route->getPath();
            }
        }
        self::assertContains('/admin/users', $paths);

        foreach ($paths as $path) {
            $this->client->request('GET', $path);
            self::assertResponseRedirects('/login', null, $path);
        }

        $this->client->loginUser($this->record('79990000010'));
        foreach ($paths as $path) {
            $this->client->request('GET', $path);
            self::assertResponseRedirects('/', null, $path);
        }

        $this->client->followRedirects();
        $this->client->request('GET', '/');
        self::assertResponseIsSuccessful();
    }

    #[Group('ACMS-CORE-0068')]
    #[Group('ACMS-CORE-0099')]
    #[Group('ACMS-CORE-1028')]
    #[Group('ACMS-US-0003')]
    public function testContactsAreKeptNormalizedAndTakenOnesNameTheirHolder(): void
    {
        $holder = $this->record('79991234567', 'holder@example.org');
        $this->client->loginUser($this->admin);

        $this->post('/admin/users/new', ['phone' => '+7 (999) 765-43-21', 'email' => 'abonent@example.org']);
        $user = $this->created();

        self::assertSame('79997654321', $user->getPhone());
        self::assertSame('abonent@example.org', $user->getEmail());

        $url = \sprintf('/admin/users/%d', $user->getId());
        foreach (['phone' => '12345', 'email' => 'no-at-sign'] as $kind => $value) {
            $page = $this->edit($url, [$kind => $value] + ['phone' => '79997654321', 'email' => 'abonent@example.org']);
            self::assertSame([self::phrase('core.contact.malformed.'.$kind), $value], [trim($page->filter('.flash-error')->text()), $page->filter('input[name="'.$kind.'"]')->attr('value')]);
        }

        $kept = $this->reread($user);
        self::assertSame('79997654321', $kept->getPhone());
        self::assertSame('abonent@example.org', $kept->getEmail());

        foreach (['phone' => '8 999 123 45 67', 'email' => 'holder@example.org'] as $kind => $value) {
            $dialog = $this->post('/admin/users/new', [$kind => $value]);
            self::assertResponseIsSuccessful();
            self::assertSame(self::phrase('core.contact.taken.'.$kind, ['id' => $holder->getId()]), trim($dialog->filter('.flash-error')->text()));
        }
        self::assertSame(3, self::service(UserRepository::class)->count([]));
    }

    #[Group('ACMS-CORE-0066')]
    #[Group('ACMS-CORE-0163')]
    #[Group('ACMS-CORE-1033')]
    #[Group('ACMS-US-0003')]
    public function testCreationAsksNothingAndKeepsWhatIsGiven(): void
    {
        $this->client->loginUser($this->admin);
        self::assertCount(0, $this->client->request('GET', '/admin/users/new')->filter('[name="role"]'), 'no feature module has a cabinet section');

        $this->post('/admin/users/new', ['role' => Role::User->value]);
        $empty = $this->created();

        self::assertSame(Status::Active, $empty->getStatus());
        self::assertSame(Role::Admin, $empty->getRole());
        $member = $this->record('79990000010');
        $this->edit(\sprintf('/admin/users/%d', $member->getId()), ['phone' => '79990000010', 'role' => Role::Admin->value]);
        self::assertSame(Role::User, $this->reread($member)->getRole(), 'a saved record keeps its role without the role field');
        self::assertNull($empty->getPhone());
        self::assertNull($empty->getEmail());
        self::assertNull($empty->getComment());

        $short = $this->post('/admin/users/new', ['password' => 'short']);
        self::assertSame(self::phrase('core.password.short', ['min' => Password::MIN_LENGTH]), trim($short->filter('.flash-error')->text()));

        $long = str_repeat('я', User::COMMENT_LIMIT + 5);
        $this->post('/admin/users/new', ['comment' => $long, 'note' => 'Key at the neighbour', 'last_name' => 'Ivanov', 'password' => 'given-password']);
        $named = $this->created();

        self::assertSame(mb_substr($long, 0, User::COMMENT_LIMIT), $named->getComment(), 'the comment is cut to the core limit');
        self::assertSame('Key at the neighbour', $named->getNote());
        self::assertSame('Ivanov', $named->getLastName());
        self::assertTrue(self::service(UserPasswordHasherInterface::class)->isPasswordValid($named, 'given-password'));
    }

    #[Group('ACMS-US-0003')]
    public function testCreationGoesToAModulePlaceAndClosesHereWhenTheModuleSays(): void
    {
        $branches = self::service(Branches::class);
        $branches->branches = ['north' => 'North office'];
        $this->client->loginUser($this->admin);
        $users = \count(self::service(UserRepository::class)->findAll());

        $form = $this->client->request('GET', '/admin/users/new');
        self::assertSame(['', 'north'], $form->filter('select[name="place"] option')->each(static fn (Crawler $option): string => (string) $option->attr('value')));

        $this->post('/admin/users/new', ['place' => 'north', 'last_name' => 'Ivanov', 'first_name' => 'Ivan', 'phone' => '+7 (999) 765-43-21', 'password' => 'given-password']);
        self::assertSame('/admin/users', $this->client->getResponse()->headers->get('HX-Redirect'));
        self::assertEquals(new Newcomer('Ivanov', 'Ivan', '', '79997654321', null, 'given-password'), $branches->created['north']);
        self::assertCount($users, self::service(UserRepository::class)->findAll());

        $branches->refusal = new Refusal(new TranslatableMessage('Branch is offline'));
        self::assertSame('Branch is offline', trim($this->post('/admin/users/new', ['place' => 'north'])->filter('.flash-error')->text()));
        self::assertSame(self::phrase('admin.user.place'), trim($this->post('/admin/users/new', ['place' => 'south'])->filter('.flash-error')->text()));

        $branches->open = false;
        self::assertSame(['north'], $this->client->request('GET', '/admin/users/new')->filter('select[name="place"] option')->each(static fn (Crawler $option): string => (string) $option->attr('value')));
        self::assertSame(self::phrase('admin.user.place'), trim($this->post('/admin/users/new', ['place' => ''])->filter('.flash-error')->text()));
        self::assertCount($users, self::service(UserRepository::class)->findAll());

        $branches->branches = [];
        self::assertCount(0, $this->client->request('GET', '/admin/users')->filter('[hx-get="/admin/users/new"]'));
        $this->client->request('GET', '/admin/users/new');
        self::assertResponseStatusCodeSame(404);
    }

    #[Group('ACMS-CORE-0101')]
    #[Group('ACMS-CORE-0163')]
    #[Group('ACMS-US-0003')]
    public function testPasswordIsIssuedByDialogAndMailedOnlyWhenAsked(): void
    {
        $this->configure(self::MAIL);
        $user = $this->record('79990000010', 'abonent@example.org');
        $bare = $this->record('79990000011');
        $this->client->loginUser($this->admin);
        $url = \sprintf('/admin/users/%d/password', $user->getId());
        $hasher = self::service(UserPasswordHasherInterface::class);

        self::assertCount(1, $this->client->request('GET', \sprintf('/admin/users/%d', $user->getId()))->filter(\sprintf('[hx-get="%s"]', $url)));

        $dialog = $this->fragment($url);
        self::assertGreaterThanOrEqual(Password::MIN_LENGTH, mb_strlen((string) $dialog->filter('input[name="password"]')->attr('value')), 'the cabinet offers a ready password');
        self::assertCount(1, $dialog->filter('input[name="mail"]'));

        $short = $this->post($url, ['password' => 'short', 'mail' => Toggle::On->value]);
        self::assertSame(self::phrase('core.password.short', ['min' => Password::MIN_LENGTH]), trim($short->filter('.flash-error')->text()));
        self::assertCount(1, $short->filter('form input[name="password"]'), 'the refusal stays in the dialog');
        self::assertEmailCount(0);
        self::assertTrue($hasher->isPasswordValid($this->reread($user), self::PASSWORD));

        $issued = $this->post($url, ['password' => 'issued-password', 'mail' => Toggle::On->value]);
        self::assertSame('issued-password', $issued->filter('#issued-password')->attr('value'));
        self::assertSame('abonent@example.org', $this->letter()->getTo()[0]->getAddress());
        self::assertStringContainsString('issued-password', $this->letterText());
        self::assertTrue($hasher->isPasswordValid($this->reread($user), 'issued-password'));

        $this->post($url, ['password' => 'unmailed-password', 'mail' => Toggle::Off->value]);
        self::assertEmailCount(0);
        self::assertTrue($hasher->isPasswordValid($this->reread($user), 'unmailed-password'));

        self::assertCount(0, $this->fragment(\sprintf('/admin/users/%d/password', $bare->getId()))->filter('input[name="mail"]'), 'a record without email is not offered a letter');
    }

    #[Group('ACMS-CORE-0074')]
    #[Group('ACMS-US-0003')]
    public function testRecordDeletedByItsUserShowsMomentUntilOperatorReturnsIt(): void
    {
        self::mockTime('2026-09-20 10:15');
        $user = $this->record('79990000010')->delete();
        $this->em->flush();
        $this->client->loginUser($this->admin);

        $page = $this->client->request('GET', \sprintf('/admin/users/%d', $user->getId()));
        self::assertSame(self::phrase('core.moment.day_time', ['at' => new \DateTimeImmutable('2026-09-20 10:15')]), self::tile($page, self::phrase('admin.user.deleted')));

        $this->client->submit($page->selectButton(self::phrase('core.action.save'))->form(['status' => Status::Active->value]));

        $returned = $this->reread($user);
        self::assertSame(Status::Active, $returned->getStatus());
        self::assertNull($returned->getDeletedAt(), 'the return from the archive takes the moment off');
        self::assertSame('79990000010', $returned->getPhone());
    }

    #[Group('ACMS-CORE-1009')]
    #[Group('ACMS-US-0003')]
    public function testProfileMarksUndeliverableMailWithReasonAndMoment(): void
    {
        self::mockTime('2026-10-16 10:00');
        $user = $this->record('79990000010', 'abonent@example.org')->markUndeliverable('550 5.1.1 User unknown');
        $this->em->flush();
        $this->client->loginUser($this->admin);

        $mail = $this->client->request('GET', \sprintf('/admin/users/%d', $user->getId()))->filter('input[name="email"]')->closest('label');
        self::assertSame(
            self::phrase('admin.user.undeliverable', ['at' => new \DateTimeImmutable('2026-10-16 10:00'), 'reason' => '550 5.1.1 User unknown']),
            $mail?->filter('.field-refusal')->text(),
        );
    }

    #[Group('ACMS-CORE-1305')]
    #[Group('ACMS-US-0105')]
    public function testProfileProvesTheConsentToAdvertisingAndItsRefusal(): void
    {
        $given = new \DateTimeImmutable('2026-10-16 10:00');
        $user = $this->record('79990000010');
        $consent = new Consent($user, ConsentKind::Advertising, '2026-10-01', null, $given, 'Receive advertising messages: sales');
        $this->em->persist($consent);
        $this->em->flush();
        $this->client->loginUser($this->admin);
        $page = \sprintf('/admin/users/%d', $user->getId());

        $info = $this->client->request('GET', $page)->filter('.info-grid')->text();
        self::assertStringContainsString(self::phrase('admin.user.advertising_given', ['given' => $given]), $info);
        self::assertStringContainsString('Receive advertising messages: sales', $info);

        self::mockTime('2026-10-17 11:00');
        ($this->em->find(Consent::class, $consent->getId()) ?? self::fail('the consent is kept'))->withdraw();
        $this->em->flush();
        self::assertStringContainsString(
            self::phrase('admin.user.advertising_withdrawn', ['given' => $given, 'withdrawn' => new \DateTimeImmutable('2026-10-17 11:00')]),
            $this->client->request('GET', $page)->filter('.info-grid')->text(),
        );
    }

    #[Group('ACMS-UI-0021')]
    #[Group('ACMS-CORE-0069')]
    #[Group('ACMS-US-0003')]
    public function testArchiveIsOwnTabAndTabsCarryCounts(): void
    {
        $served = $this->record('79990000010');
        $stopped = $this->record('79990000011')->setStatus(Status::Stopped);
        $archived = $this->record('79990000012')->setStatus(Status::Archived);
        $this->em->flush();
        $this->client->loginUser($this->admin);

        self::assertSame(
            [self::phrase('admin.menu.users').' 3', self::phrase('admin.users.archive').' 1'],
            $this->client->request('GET', '/admin/users')->filter('.tabs .tab')->each(static fn (Crawler $tab): string => trim($tab->text())),
        );
        self::assertEqualsCanonicalizing([$this->admin->getId(), $served->getId(), $stopped->getId()], self::ids($this->fragment('/admin/users')));
        self::assertSame([$archived->getId()], self::ids($this->fragment('/admin/users?tab=archive')));
    }

    #[Group('ACMS-UI-0040')]
    #[Group('ACMS-UI-0259')]
    #[Group('ACMS-UI-0024')]
    #[Group('ACMS-CORE-0069')]
    #[Group('ACMS-US-0003')]
    public function testMenuOfARowActsOnTheRecordAndLeavesTheOperatorInTheList(): void
    {
        $user = $this->record('79990000010');
        $kept = $this->record('79990000011');
        self::service(OpenPolicy::class)->kept = [(int) $kept->getId() => new Refusal(new TranslatableMessage('The record has operations'))];
        $this->client->loginUser($this->admin);

        $menu = fn (User $of): Crawler => $this->arrive('/admin/users')->filter('#user-menu-'.$of->getId());
        $labels = static fn (Crawler $menu): array => $menu->filter('a, button')->each(static fn (Crawler $item): string => trim($item->text()));
        $phrases = static fn (string ...$keys): array => array_map(self::phrase(...), $keys);

        self::assertSame($phrases('core.action.edit', 'admin.user.new_password', 'admin.user.history', 'admin.user.stop', 'core.action.drop', 'admin.user.switch'), $labels($menu($user)));
        self::assertSame($phrases('core.action.edit', 'admin.user.new_password', 'admin.user.history', 'admin.user.stop', 'admin.user.archive', 'admin.user.switch'), $labels($menu($kept)),
            'a record a module keeps goes to the archive instead of the removal');
        self::assertCount(2, $menu($kept)->filter('form button[data-confirm]'), 'turning off and the archive ask first');
        self::assertSame($phrases('core.action.edit', 'admin.user.new_password', 'admin.user.history'), $labels($menu($this->admin)), 'the own record is neither stopped nor removed');
        self::assertSame($phrases('admin.user.new_password', 'admin.user.stop', 'core.action.drop'), $labels($this->arrive('/admin/users/'.$user->getId())->filter('#user-menu-'.$user->getId())),
            'the page of a record has its tabs open, the menu does not repeat them');

        foreach ([[$user, 'stop', Status::Stopped], [$user, 'serve', Status::Active], [$kept, 'archive', Status::Archived]] as [$of, $action, $status]) {
            $this->client->submit($menu($of)->selectButton(self::phrase('admin.user.'.$action))->form());
            self::assertResponseRedirects('/admin/users');
            self::assertSame($status, $this->reread($of)->getStatus(), $action);
        }
    }

    #[Group('ACMS-UI-0015')]
    #[Group('ACMS-UI-0016')]
    #[Group('ACMS-UI-0255')]
    #[Group('ACMS-CORE-0076')]
    #[Group('ACMS-CORE-1160')]
    #[Group('ACMS-US-0003')]
    public function testUserListNamesRecordByLoginAndCarriesModuleColumnsBeforeState(): void
    {
        $owing = $this->record('79990000010')->setComment('b');
        $paid = $this->record('79990000011', 'paid@example.org')->setComment('a');
        $this->em->flush();
        $ledger = self::service(Ledger::class);
        $ledger->balances = [(int) $owing->getId() => '-150', (int) $paid->getId() => '300'];
        $this->client->loginUser($this->admin);

        $listing = $this->fragment('/admin/users');

        $login = self::phrase('core.user.login');
        self::assertSame(
            [$login, Ledger::LABEL, self::phrase('core.user.created'), self::phrase('core.column.status'), ''],
            $listing->filter('thead th')->each(static fn (Crawler $head): string => trim($head->text())),
        );

        $row = 'u'.$owing->getId();
        $name = self::cell($listing, $row, $login)->filter('a');
        self::assertSame($row, trim($name->text()), 'the login of the module names the record');
        self::assertSame(\sprintf('/admin/users/%d', $owing->getId()), $name->attr('href'), 'the login leads to the card');
        $marks = static fn (User $of): array => self::cell($listing, 'u'.$of->getId(), $login)->filter('.person-admin')->extract(['title']);
        self::assertSame([[self::phrase('admin.user.admin')], []], [$marks($this->admin), $marks($owing)], 'an administrator is told apart');
        self::assertSame('-150', trim(self::cell($listing, $row, Ledger::LABEL)->filter('.minus')->text()));
        self::assertSame([self::ids($listing)], $ledger->asked, 'the module gives the cells of the page at once');

        $pair = [(int) $paid->getId(), (int) $owing->getId()];
        $sorted = fn (string $order): array => self::ids($this->fragment('/admin/users?sort='.Ledger::BALANCE.'&order='.$order));
        foreach (['asc' => $pair, 'desc' => array_reverse($pair)] as $order => $expected) {
            self::assertSame($expected, array_values(array_intersect($sorted($order), $pair)), 'a column of a module sorts the listing by the order of the module');
        }

        $unlisted = (int) $this->admin->getId();
        foreach ([array_reverse($pair), $pair] as $ledger->order) {
            self::assertSame([$unlisted, ...$ledger->order], $sorted('asc'), 'the ids of a source out of the database are the order, a record out of them has the least value');
            self::assertSame([...array_reverse($ledger->order), $unlisted], $sorted('desc'));
        }
    }

    #[Group('ACMS-UI-0010')]
    #[Group('ACMS-UI-0011')]
    #[Group('ACMS-US-0003')]
    public function testSearchTakesFieldsOfStoryAndStateNarrowsList(): void
    {
        $found = $this->record('79991112233', 'north@example.org')->setComment('North 12')->setNote('Key at the neighbour')->setName('Ivanov', 'Petr', null);
        $stopped = $this->record('79994445566')->setStatus(Status::Stopped);
        $this->em->flush();
        self::service(Ledger::class)->balances = [(int) $found->getId() => 'ledger-150'];
        $this->client->loginUser($this->admin);

        foreach (['north@example', 'north 12', 'neighbour', 'ivanov', '1112233', '79991112233', '+7 999 111-22-33', 'ledger-150'] as $term) {
            self::assertSame([$found->getId()], self::ids($this->fragment('/admin/users?q='.rawurlencode($term))), $term);
        }
        self::assertSame([], self::ids($this->fragment('/admin/users?q='.rawurlencode('North 4445566'))), 'a term with letters is no phone');

        self::assertSame([$stopped->getId()], self::ids($this->fragment('/admin/users?state='.Status::Stopped->value)));
        self::assertEqualsCanonicalizing([$this->admin->getId(), $found->getId()], self::ids($this->fragment('/admin/users?state='.Status::Active->value)));

        $page = $this->client->request('GET', '/admin/users');
        $search = $page->filter('.table-filters input[type="search"]');
        self::assertStringEndsWith('-data', (string) $search->attr('hx-target'), 'the typed field redraws only the data of the listing');
        self::assertCount(0, $page->filter('[id$="-data"] .table-filters'));
        self::assertNull($page->filter('.table-filters select')->attr('hx-target'), 'the choice redraws the listing whole');
    }

    #[Group('ACMS-TEST-0034')]
    #[Group('ACMS-UI-0015')]
    #[Group('ACMS-US-0003')]
    public function testListingTakesRowsByOneQuery(): void
    {
        $this->client->loginUser($this->admin);

        $this->assertListingKeepsItsQueries('/admin/users', function (int $from, int $to): void {
            for ($number = $from; $number <= $to; ++$number) {
                $this->record(\sprintf('7999100%04d', $number), \sprintf('row%d@example.org', $number))->setComment('Row '.$number);
            }
            $this->em->flush();
        });
    }

    #[Group('ACMS-CORE-0066')]
    #[Group('ACMS-CORE-0067')]
    #[Group('ACMS-US-0003')]
    public function testNotesLiveOnOwnTabAndSaveApartFromProfile(): void
    {
        $user = $this->record('79990000010')->setComment('North 12')->setNote('Former note');
        $this->em->flush();
        $this->client->loginUser($this->admin);

        $notes = $this->client->request('GET', \sprintf('/admin/users/%d?tab=notes', $user->getId()));
        self::assertContains(self::phrase('admin.user.notes'), $notes->filter('.tab')->each(static fn (Crawler $tab): string => trim($tab->text())));

        $this->client->submit($notes->selectButton(self::phrase('core.action.save'))->form(['note' => 'Key at the neighbour']));
        self::assertResponseRedirects(\sprintf('/admin/users/%d?tab=notes', $user->getId()));

        $profile = $this->client->request('GET', \sprintf('/admin/users/%d', $user->getId()));
        self::assertCount(0, $profile->filter('form textarea[name="note"]'), 'the profile carries no notes');
        $this->client->submit($profile->selectButton(self::phrase('core.action.save'))->form(['comment' => 'South 3']));

        $saved = $this->reread($user);
        self::assertSame('Key at the neighbour', $saved->getNote(), 'the profile leaves the notes as they are');
        self::assertSame('South 3', $saved->getComment());
    }

    #[Group('ACMS-CORE-0072')]
    #[Group('ACMS-CORE-1168')]
    #[Group('ACMS-UI-0026')]
    #[Group('ACMS-US-0003')]
    public function testRemovalTakesCoreRecordsAlong(): void
    {
        $user = $this->record('79990000010', 'gone@example.org');
        $avatar = $this->avatar($user);
        $this->em->persist(new Login($user, null, null, null));
        $this->em->persist(new ConnectedService($user, 'wicket', 'profile-1', null));
        $this->em->persist(new Confirmation($user, 'gone@example.org', Purpose::Contact, Kind::Link, hash('sha256', 'link')));
        $this->em->persist(new Consent($user, ConsentKind::Offer, '1', null));
        $this->em->persist(new Notice($user, 'core.event.password_issued', 'email', 'gone@example.org', 'Letter'));
        $this->em->flush();
        $id = $user->getId();
        $this->client->loginUser($this->admin);

        $shown = $this->client->request('GET', '/admin/users')->filter(\sprintf('img.avatar[src="/avatars/%s"]', $avatar));
        self::assertCount(1, $shown, 'the list shows the avatar of the user');
        $this->client->request('GET', '/avatars/'.$avatar);
        self::assertResponseIsSuccessful();

        $page = $this->client->request('GET', \sprintf('/admin/users/%d', $id));
        self::assertNotSame('', (string) $page->filter('form[action$="/drop"] button')->attr('data-confirm'), 'the removal asks first');
        self::assertCount(0, $page->filter('.menu input[name="status"][value="archived"]'));

        $this->post(\sprintf('/admin/users/%d/drop', $id));
        self::assertResponseRedirects('/admin/users');

        self::assertNull(self::service(UserRepository::class)->find($id));
        foreach (['login', 'connected_service', 'confirmation', 'consent', 'notice'] as $table) {
            self::assertSame(0, (int) $this->em->getConnection()->fetchOne(\sprintf('SELECT COUNT(*) FROM %s WHERE user_id = ?', $table), [$id]), $table);
        }
        self::assertNull(self::service(Avatars::class)->path($avatar), 'the removal drops the avatar');
    }

    #[Group('ACMS-CORE-1373')]
    #[Group('ACMS-US-0003')]
    public function testRefusalOfModuleStopsRemovalUntilNextTry(): void
    {
        $id = $this->record('79990000010')->getId();
        $url = \sprintf('/admin/users/%d', $id);
        $policy = self::service(OpenPolicy::class);
        $policy->held = new Refusal(new TranslatableMessage('The server still holds the account'));
        $this->client->loginUser($this->admin);

        $this->post($url.'/drop');
        self::assertResponseRedirects($url);
        self::assertSame('The server still holds the account', self::toast($this->client->followRedirect(), 'error'));
        self::assertNotNull(self::service(UserRepository::class)->find($id));

        $policy->held = null;
        $this->post($url.'/drop');
        self::assertResponseRedirects('/admin/users');
        self::assertNull(self::service(UserRepository::class)->find($id));
    }

    #[Group('ACMS-CORE-0071')]
    #[Group('ACMS-US-0003')]
    public function testOwnRecordIsNeitherRemovedNorSwitched(): void
    {
        $other = $this->record('79990000010');
        $this->client->loginUser($this->admin);
        $url = \sprintf('/admin/users/%d', $this->admin->getId());

        $own = $this->client->request('GET', $url);
        self::assertCount(0, $own->filter('form[action$="/drop"], form[action$="/state"]'));
        self::assertCount(0, $own->filter('[name="status"], [name="role"]'));

        $this->post($url.'/drop');
        self::assertResponseRedirects($url);
        self::assertSame(self::phrase('core.user.remove_self'), self::toast($this->client->followRedirect(), 'error'));

        $this->edit($url, ['phone' => '79990000001', 'status' => Status::Stopped->value, 'role' => Role::User->value]);
        $kept = $this->reread($this->admin);
        self::assertSame(Role::Admin, $kept->getRole());
        self::assertSame(Status::Active, $kept->getStatus());

        $page = $this->client->request('GET', \sprintf('/admin/users/%d', $other->getId()));
        self::assertCount(1, $page->filter('form[action$="/drop"]'));
        self::assertCount(1, $page->filter('select[name="status"]'));
    }

    #[Group('ACMS-CORE-0021')]
    #[Group('ACMS-US-0003')]
    public function testDashboardCountsUsersOutOfTheArchive(): void
    {
        $this->record('79990000010');
        $this->record('79990000011')->setStatus(Status::Archived);
        $this->em->flush();
        $this->client->loginUser($this->admin);

        $page = $this->client->request('GET', '/admin');

        self::assertSame('2', self::tile($page, self::phrase('admin.dashboard.users')));
        self::assertSame('1', self::tile($page, self::phrase('core.state.archived')), 'the archive is counted by its own tile');
    }

    #[Group('ACMS-CORE-0053')]
    #[Group('ACMS-CORE-0054')]
    #[Group('ACMS-CORE-0055')]
    #[Group('ACMS-CORE-1067')]
    #[Group('ACMS-CORE-0057')]
    #[Group('ACMS-CORE-1049')]
    #[Group('ACMS-CORE-1050')]
    #[Group('ACMS-US-0004')]
    public function testSettingsPageSavesWholeAndRefusesValueOutsideItsForm(): void
    {
        $this->client->loginUser($this->admin);
        $brand = self::SETTINGS.Page::Brand->value;

        $general = $this->client->request('GET', '/admin/settings');
        self::assertSame(self::phrase(Page::General->label()), trim($general->filter('.subnav-item.active')->text()), 'the settings open on the general page');
        $menu = self::subnav($general);
        $named = array_map(static fn (Field $field): ?Page => $field->page, self::service(Catalog::class)->fields());
        self::assertSame(
            [self::phrase('admin.settings.system'), [[null, array_map(static fn (Page $page): string => self::phrase($page->label()), array_values(array_filter(Page::cases(), static fn (Page $page): bool => \in_array($page, $named, true))))]]],
            $menu[0],
            'the system pages with fields go first in their order',
        );
        $collator = new \Collator(self::service(Language::class)->instance());
        foreach (\array_slice($menu, 1) as [, $subgroups]) {
            foreach ([array_values(array_filter(array_column($subgroups, 0), is_string(...))), ...array_column($subgroups, 1)] as $labels) {
                $sorted = $labels;
                $collator->sort($sorted);
                self::assertSame($sorted, $labels, 'the kinds and the module pages go by their title');
            }
        }
        self::assertCount(0, $general->filter('.subnav-page .section-head'), 'the page has the fields of one block');
        self::assertCount(1, $general->filter(\sprintf('.subnav-page select[name="value[%s]"]', Language::NAME)));
        self::assertSame(Toggle::Off->value, $general->filter(\sprintf('select[name="value[%s]"] option[selected]', Indexing::NAME))->attr('value'),
            'an unset switch shows its off state');

        $page = $this->client->request('GET', $brand);
        $names = $page->filter('form [name]')->each(static fn (Crawler $node): string => (string) $node->attr('name'));
        self::assertNotContains(Brand::TITLE, $names, 'PHP replaces the dot of a field name');
        self::assertContains(\sprintf('value[%s]', Brand::TITLE), $names);
        self::assertSame(
            [self::phrase('admin.setting.unset'), ...array_map(static fn (Theme $theme): string => self::phrase($theme->label()), Theme::cases())],
            $page->filter(\sprintf('select[name="value[%s]"] option', Brand::THEME))->each(static fn (Crawler $option): string => trim($option->text())),
            'an unset choice goes with an empty variant first',
        );

        $this->client->submit($page->selectButton(self::phrase('core.action.save'))->form([
            \sprintf('value[%s]', Brand::TITLE) => 'Village network',
            \sprintf('value[%s]', Brand::THEME) => Theme::Dark->value,
        ]));
        self::assertResponseRedirects($brand);

        $settings = self::service(Settings::class);
        self::assertSame('Village network', $settings->get(Brand::TITLE));
        self::assertSame(Theme::Dark->value, $this->client->request('GET', $brand)
            ->filter(\sprintf('select[name="value[%s]"] option[selected]', Brand::THEME))->attr('value'));

        $this->edit($brand, ['value' => [Brand::TITLE => 'Village', Brand::THEME => 'purple']]);
        self::assertResponseRedirects();
        self::assertNotSame('', self::toast($this->client->followRedirect(), 'error'));
        self::assertSame(Theme::Dark->value, $settings->get(Brand::THEME), 'the value outside the form is refused');
        self::assertSame('Village', $settings->get(Brand::TITLE), 'other fields of the page are saved');

        $this->edit(self::SETTINGS.Page::Mail->value, ['value' => [QuietHours::FROM => '25:99', QuietHours::TO => '08:00']]);
        self::assertNotSame('', self::toast($this->client->followRedirect(), 'error'));
        self::assertSame('', $settings->get(QuietHours::FROM));
        self::assertSame('08:00', $settings->get(QuietHours::TO));
    }

    #[Group('ACMS-CORE-0161')]
    #[Group('ACMS-CORE-1220')]
    #[Group('ACMS-US-0004')]
    public function testStoredSecretOfModulePageIsNamedAndDroppedByItsButton(): void
    {
        $this->client->loginUser($this->admin);
        $this->configure(WardCaptcha::enabled());
        self::service(HttpAnswers::class)->respond([new JsonMockResponse(['success' => false]), new JsonMockResponse(['success' => false])]);
        $secret = WardCaptcha::SETTINGS.Key::Secret->value;

        $page = $this->client->request('GET', self::SETTINGS.'modules/ward');
        self::assertSame(self::phrase('theme.secret.stored'), $page->filter(\sprintf('input[name="value[%s]"]', $secret))->attr('placeholder'));
        self::assertSame(self::phrase('core.captcha.probe.accepted'), trim($page->filter('.subnav-page .badge')->last()->text()), 'the page names the answer of the service');

        $this->client->submit($page->filter(\sprintf('button[name="drop[%s]"]', $secret))->form());
        self::assertSame('', self::service(Settings::class)->get($secret));
    }

    #[Group('ACMS-CORE-0058')]
    #[Group('ACMS-CORE-0059')]
    #[Group('ACMS-CORE-0161')]
    #[Group('ACMS-US-0004')]
    public function testMailAccountIsEditedByItsDialogWhole(): void
    {
        $this->client->loginUser($this->admin);
        $settings = self::service(Settings::class);
        $dialog = '/admin/settings/credentials/'.MailChannel::ACCOUNT;
        $login = \sprintf('value[%s]', MailChannel::LOGIN);
        $password = \sprintf('value[%s]', MailChannel::PASSWORD);

        $page = $this->client->request('GET', self::SETTINGS.Page::Mail->value.'/server');
        $names = $page->filter('form [name]')->each(static fn (Crawler $node): string => (string) $node->attr('name'));
        self::assertContains(\sprintf('value[%s]', MailChannel::HOST), $names);
        self::assertNotContains($login, $names, 'the access data is not in the form of the page');
        self::assertNotContains($password, $names);
        self::assertCount(1, $page->filter(\sprintf('[hx-get="%s"]', $dialog)));

        $fresh = $this->fragment($dialog);
        self::assertSame(
            [self::phrase('core.setting.mail_login'), self::phrase('core.setting.mail_password')],
            $fresh->filter('form label')->each(static fn (Crawler $label): string => trim($label->text())),
        );
        $this->client->submit($fresh->selectButton(self::phrase('core.action.save'))->form([$login => 'robot', $password => 'mail-secret'], 'POST'));
        self::assertResponseHeaderSame('HX-Redirect', $dialog);
        self::assertSame('robot', $settings->get(MailChannel::LOGIN));
        self::assertSame('mail-secret', $settings->get(MailChannel::PASSWORD));

        $stored = $this->fragment($dialog);
        self::assertSame('', (string) $stored->filter(\sprintf('input[name="%s"]', $password))->attr('value'), 'the secret does not go out');
        self::assertSame(self::phrase('theme.secret.stored'), $stored->filter(\sprintf('input[name="%s"]', $password))->attr('placeholder'), 'the field names the stored secret');
        $this->client->submit($stored->selectButton(self::phrase('core.action.save'))->form([$login => 'robot2', $password => ''], 'POST'));
        self::assertSame('robot2', $settings->get(MailChannel::LOGIN));
        self::assertSame('mail-secret', $settings->get(MailChannel::PASSWORD), 'an empty field keeps the stored secret');

        $this->client->submit($this->fragment($dialog)->filter('#credentials-drop')->form());
        self::assertSame('', $settings->get(MailChannel::LOGIN));
        self::assertSame('', $settings->get(MailChannel::PASSWORD));
    }

    #[Group('ACMS-UI-0221')]
    #[Group('ACMS-UI-0223')]
    #[Group('ACMS-US-0003')]
    #[Group('ACMS-US-0004')]
    public function testFormOpenedBeforeAnotherEditIsRefused(): void
    {
        $user = '/admin/users/'.$this->record('79990000010')->getId();
        $this->client->loginUser($this->admin);
        $setting = static fn (string $name): \Closure => static fn (string $text): array => ['value' => [$name => $text]];

        $this->assertStaleFormRefused($user, static fn (string $comment): array => ['comment' => $comment, 'phone' => '79990000010'], 'comment');
        $this->assertStaleFormRefused($user.'/note', static fn (string $note): array => ['note' => $note], 'note', $user.'?tab=notes');
        $this->assertStaleFormRefused(self::SETTINGS.Page::Brand->value, $setting(Brand::TITLE), \sprintf('value[%s]', Brand::TITLE));
        $this->assertStaleFormRefused(self::SETTINGS.'credentials/'.MailChannel::ACCOUNT, $setting(MailChannel::LOGIN), \sprintf('value[%s]', MailChannel::LOGIN));
        $this->assertStaleFormRefused('/admin/references/translations/en/messages/admin.menu.users', static fn (string $text): array => ['value' => $text], 'value');
    }

    #[Group('ACMS-CORE-0061')]
    #[Group('ACMS-UI-0007')]
    #[Group('ACMS-UI-0141')]
    #[Group('ACMS-UI-0185')]
    #[Group('ACMS-UI-0292')]
    #[Group('ACMS-US-0004')]
    public function testBrandImagesAreUploadedServedAndDropped(): void
    {
        $this->configure([Brand::TITLE => 'Village network']);
        $this->client->loginUser($this->admin);
        $brand = self::SETTINGS.Page::Brand->value;

        $this->edit($brand, [], ['value' => [Brand::ICON => $this->picture('icon.png')]]);
        self::assertResponseRedirects();

        $this->client->request('GET', '/setting/'.Brand::ICON);
        self::assertResponseIsSuccessful();
        self::assertResponseHasHeader('ETag');
        self::assertStringContainsString('no-cache', (string) $this->client->getResponse()->headers->get('Cache-Control'), 'the address without the content version is revalidated');
        self::assertStringContainsString('sandbox', (string) $this->client->getResponse()->headers->get('Content-Security-Policy'));
        $this->client->request('GET', '/setting/'.Brand::LOGO);
        self::assertResponseStatusCodeSame(404);

        $header = $this->client->request('GET', '/admin');
        self::assertSame('Village network', trim($header->filter('.header-logo span')->text()), 'without a logo the title carries the brand');
        $icon = (string) $header->filter('link[rel="icon"]')->attr('href');
        self::assertStringContainsString('/setting/'.Brand::ICON.'?v=', $icon);
        $this->client->request('GET', $icon);
        self::assertStringContainsString('immutable', (string) $this->client->getResponse()->headers->get('Cache-Control'), 'the address with the content version is kept for good');
        self::assertStringContainsString('sandbox', (string) $this->client->getResponse()->headers->get('Content-Security-Policy'));
        self::assertStringEndsWith('/setting/'.Brand::ICON, (string) $this->client->request('GET', $brand)->filter('.picture-preview img')->attr('src'));

        $this->edit($brand, [], ['value' => [Brand::LOGO => $this->picture('logo.png')]]);
        $logo = $this->client->request('GET', '/admin')->filter('.header-logo');
        self::assertCount(0, $logo->filter('span'), 'the logo stands in place of the title');
        self::assertSame('Village network', $logo->filter('img')->attr('alt'));
        $light = 'data:image/png;base64,'.base64_encode(self::dot());
        self::assertSame($light, $logo->filter('img')->attr('src'), 'the page carries the logo in itself');

        $this->edit($brand, [], ['value' => [Brand::ICON => $this->scratchFile('icon.svg', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 8 8"><rect width="8" height="8" fill="#00f"/></svg>')]]);
        self::assertNotSame($icon, $this->client->request('GET', '/admin')->filter('link[rel="icon"]')->attr('href'), 'new content takes a new address');
        $this->client->request('GET', $icon);
        self::assertSame('image/svg+xml', $this->client->getResponse()->headers->get('Content-Type'), 'a former address takes the current content');
        self::assertStringContainsString('no-cache', (string) $this->client->getResponse()->headers->get('Cache-Control'));

        $this->configure([Brand::LOGO_TITLE => Toggle::On->value]);
        $titled = $this->client->request('GET', '/admin')->filter('.header-logo');
        self::assertSame('Village network', trim($titled->filter('span')->text()), 'the title stands beside the logo');
        self::assertSame('', $titled->filter('img')->attr('alt'));
        $this->configure([Brand::LOGO_TITLE => Toggle::Off->value]);

        $this->configure([Brand::THEME => Theme::Dark->value]);
        self::assertSame($light, $this->client->request('GET', '/admin')->filter('.header-logo img')->attr('src'), 'without a dark theme logo the dark theme keeps the logo');
        $dark = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 8 8"><rect width="8" height="8" fill="#000"/></svg>';
        $this->edit($brand, [], ['value' => [Brand::LOGO_DARK => $this->scratchFile('logo-dark.svg', $dark)]]);
        $drawn = 'data:image/svg+xml;base64,'.base64_encode($dark);
        foreach (Theme::cases() as $theme) {
            $this->configure([Brand::THEME => $theme->value]);
            self::assertSame([$drawn], $this->client->request('GET', '/admin')->filter('.header-logo img')->extract(['src']), 'the header is dark in every theme');
        }
        $this->client->restart();
        foreach ([[Theme::Light, [$light]], [Theme::Dark, [$drawn]], [Theme::System, [$light, $drawn]]] as [$theme, $logos]) {
            $this->configure([Brand::THEME => $theme->value]);
            self::assertSame($logos, $this->client->request('GET', '/login')->filter('.auth-logo img')->extract(['src']), $theme->value);
        }
        $this->client->loginUser($this->admin);

        $this->edit($brand, ['drop' => [Brand::ICON => '1']]);
        self::assertSame('', self::service(Settings::class)->get(Brand::ICON));
        $this->client->request('GET', '/setting/'.Brand::ICON);
        self::assertResponseStatusCodeSame(404);
    }

    #[Group('ACMS-UI-0144')]
    #[Group('ACMS-UI-0145')]
    #[Group('ACMS-US-0004')]
    public function testThemedLogoGoesCleanIntoThePageAndPartOfTheTitleTakesTheBrandColor(): void
    {
        $this->client->loginUser($this->admin);
        $brand = self::SETTINGS.Page::Brand->value;
        $this->configure([Brand::TITLE => 'AdzerCMS', Brand::TITLE_ACCENT => 'CMS', Brand::LOGO_TITLE => Toggle::On->value]);
        $logo = static fn (string $fill): string => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 8 8" onload="alert(1)"><rect width="8" height="8" fill="'.$fill.'"/><script>alert(1)</script></svg>';

        $this->edit($brand, [], ['value' => [Brand::LOGO => $this->scratchFile('logo.svg', $logo('var(--primary, #00f)'))]]);
        $header = $this->client->request('GET', '/admin')->filter('.header-logo');
        self::assertCount(0, $header->filter('img'), 'a logo of the theme colors goes into the page');
        self::assertSame('var(--primary, #00f)', $header->filter('.brand-mark svg rect')->attr('fill'));
        self::assertCount(0, $header->filter('.brand-mark script'));
        self::assertNull($header->filter('.brand-mark svg')->attr('onload'));
        self::assertSame('AdzerCMS', trim($header->filter('span:not(.brand-mark)')->text()));
        self::assertSame('CMS', $header->filter('.brand-accent')->text());

        $this->configure([Brand::TITLE_ACCENT => 'absent']);
        self::assertCount(0, $this->client->request('GET', '/admin')->filter('.header-logo .brand-accent'), 'a part outside the title colors nothing');

        $this->edit($brand, [], ['value' => [Brand::LOGO => $this->scratchFile('logo.svg', $logo('#00f'))]]);
        $plain = $this->client->request('GET', '/admin')->filter('.header-logo');
        self::assertCount(0, $plain->filter('.brand-mark'), 'a logo of its own colors stays a picture');
        self::assertSame('data:image/svg+xml;base64,'.base64_encode($logo('#00f')), $plain->filter('img')->attr('src'));
    }

    #[Group('ACMS-UI-0086')]
    #[Group('ACMS-UI-0127')]
    #[Group('ACMS-UI-0088')]
    #[Group('ACMS-US-0004')]
    public function testBrandColorIsSchemeOfThemeOrOwnColorResetToTheFirstScheme(): void
    {
        $this->client->loginUser($this->admin);
        $schemes = (self::service(Catalog::class)->fields()[Brand::COLOR] ?? self::fail('the theme declares no palette'))->schemes;
        $brand = self::SETTINGS.Page::Brand->value;
        $field = \sprintf('value[%s]', Brand::COLOR);
        $picked = \sprintf('input[name="%s"][checked]', $field);
        $reset = \sprintf('button[name="drop[%s]"]', Brand::COLOR);

        $page = $this->client->request('GET', $brand);
        self::assertSame(
            array_map(static fn (Scheme $scheme): string => $scheme->key, $schemes),
            $page->filter(\sprintf('input.swatch[name="%s"]', $field))->each(static fn (Crawler $swatch): string => (string) $swatch->attr('value')),
        );
        self::assertSame($schemes[0]->key, $page->filter($picked)->attr('value'), 'the first scheme stands for an empty setting');
        self::assertSame('--brand: '.$schemes[0]->color, $page->filter('html')->attr('style'));
        self::assertCount(0, $page->filter($reset), 'an empty setting has nothing to reset');

        $this->edit($brand, ['value' => [Brand::COLOR => $schemes[1]->key]]);
        self::assertSame('--brand: '.$schemes[1]->color, $this->client->request('GET', '/admin')->filter('html')->attr('style'));

        $this->edit($brand, ['value' => [Brand::COLOR => '#C8F031']]);
        $own = $this->client->request('GET', $brand);
        self::assertSame('#c8f031', $own->filter($picked)->attr('value'), 'the own color is the picked one');
        self::assertSame('--brand: #c8f031', $own->filter('html')->attr('style'));

        $this->client->submit($own->filter($reset)->form());
        self::assertSame('', self::service(Settings::class)->get(Brand::COLOR), 'the reset clears the setting');
        self::assertSame($schemes[0]->key, $this->client->request('GET', $brand)->filter($picked)->attr('value'));
    }

    #[Group('ACMS-CORE-0027')]
    public function testFormWithoutTokenIsRefused(): void
    {
        $this->client->loginUser($this->admin);

        $this->client->request('POST', '/admin/users/new', ['comment' => 'North 12']);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(0, self::service(UserRepository::class)->count(['comment' => 'North 12']));
    }

    private function switchLinks(User $user): Crawler
    {
        return $this->client->request('GET', \sprintf('/admin/users/%d', $user->getId()))->filter('a[href*="_switch_user"]');
    }

    private function created(): User
    {
        self::assertResponseStatusCodeSame(204);
        $address = (string) $this->client->getResponse()->headers->get('HX-Redirect');

        return 1 === preg_match('#^/admin/users/(\d+)$#', $address, $match)
            ? self::service(UserRepository::class)->find((int) $match[1]) ?? self::fail('the created record does not exist')
            : self::fail('the creation leads nowhere: '.$address);
    }

    /** @return list<int> */
    private static function ids(Crawler $listing): array
    {
        return $listing->filter('tbody tr[data-href]')->each(static fn (Crawler $row): int => (int) basename((string) $row->attr('data-href')));
    }
}

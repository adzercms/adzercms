<?php

declare(strict_types=1);

namespace AdzerCMS\TelegramApp\Tests;

use AdzerCMS\Contracts\Notice\BotGateway;
use AdzerCMS\Core\Account\Status;
use AdzerCMS\Core\Account\Theme;
use AdzerCMS\Core\Entity\ConnectedService;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Module\Switches;
use AdzerCMS\Core\Repository\ConnectedServiceRepository;
use AdzerCMS\Core\Repository\LoginRepository;
use AdzerCMS\Core\Tests\Account\Fixture\OpenPolicy;
use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\Browser;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\HttpAnswers;
use AdzerCMS\Core\Tests\Login\Fixture\Latch\LatchService;
use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\TelegramApp\Controller\EntryController;
use AdzerCMS\TelegramApp\InitData;
use AdzerCMS\TelegramApp\Launch;
use AdzerCMS\TelegramApp\TelegramApp;
use AdzerCMS\TelegramApp\Tests\Fixture\Neighbour;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\BrowserKit\Cookie as BrowserCookie;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;

use function Symfony\Component\Clock\now;

#[Group('ACMS-US-0083')]
final class MiniAppTest extends SchemaTestCase
{
    use Accounts;
    use Browser;
    use Configuration;

    private const ADDRESS = '/telegram-app';
    private const START = '/telegram-app/start';
    private const LINK = '/telegram-app/link';
    private const CONSENT = 'form[action="'.self::LINK.'"]';
    private const CABINET = '/cabinet';
    private const BOT = '7342037359';
    private const SIGNED_BY_TELEGRAM = 'user=%7B%22id%22%3A279058397%2C%22first_name%22%3A%22Vladislav%20%2B%20-%20%3F%20%5C%2F%22%2C%22last_name%22%3A%22Kibenko%22%2C%22username%22%3A%22vdkfrost%22%2C%22language_code%22%3A%22ru%22%2C%22is_premium%22%3Atrue%2C%22allows_write_to_pm%22%3Atrue%2C%22photo_url%22%3A%22https%3A%5C%2F%5C%2Ft.me%5C%2Fi%5C%2Fuserpic%5C%2F320%5C%2F4FPEE4tmP3ATHa57u6MqTDih13LTOiMoKoLDRG4PnSA.svg%22%7D&chat_instance=8134722200314281151&chat_type=private&auth_date=1733584787&signature=zL-ucjNyREiHDE8aihFwpfR9aggP2xiAo3NSpfe-p7IbCisNlDKlo7Kb6G4D0Ao2mBrSgEk4maLSdv6MLIlADQ&hash=2174df5b000556d044f3f020384e879c8efcab55ddea2ced4eb752e93e7080d6';
    private const SIGNED_AT = '@1733584800';
    private const PHONE = '+7 900 111-22-33';

    /** @var non-empty-string */
    private string $secret;

    protected function setUp(): void
    {
        parent::setUp();
        $this->configure([
            'telegramapp.'.Switches::ENABLED => '1',
            'telegramapp.'.TelegramApp::BOT => self::BOT,
        ]);
        self::service(HttpAnswers::class)->respond(static fn (): MockResponse => new MockResponse('', ['http_code' => 404]));
    }

    #[Group('ACMS-TGA-0002')]
    #[Group('ACMS-TGA-0004')]
    #[Group('ACMS-TGA-0006')]
    #[Group('ACMS-CORE-0103')]
    public function testPersonCreatesAccountByLaunchDataSignedByTelegram(): void
    {
        self::mockTime(self::SIGNED_AT);
        self::service(OpenPolicy::class)->registration = true;

        $this->launch(self::SIGNED_BY_TELEGRAM);
        self::assertResponseRedirects(self::START);
        self::assertNull($this->owner('279058397'), 'opening alone creates no account');

        $this->client->submit($this->client->followRedirect()->filter('form')->form());
        self::assertResponseRedirects(self::CABINET);

        $user = $this->owner('279058397') ?? self::fail('no account of the profile');
        self::assertSame(['Vladislav + - ? /', 'Kibenko', null, null], [$user->getFirstName(), $user->getLastName(), $user->getPhone(), $user->getEmail()]);
        self::assertSame('@vdkfrost', self::service(ConnectedServiceRepository::class)->of($user)[TelegramApp::SERVICE]->getAccount());
    }

    #[Group('ACMS-TGA-0002')]
    #[Group('ACMS-TGA-0005')]
    public function testLaunchDataOfAnotherBotTextTimeOrSiteIsRefused(): void
    {
        $this->sign();
        $good = $this->data();
        $cases = [
            'another bot' => $this->data(bot: '7000000000'),
            'changed text' => str_replace('johndoe', 'intruder', $good),
            'no signature' => explode('&signature=', $good)[0],
            'stale' => $this->data(age: Launch::LIFETIME + 1),
            'nobody' => $this->data(user: null),
        ];

        foreach ($cases as $case => $data) {
            $page = $this->launch($data);
            self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY, $case);
            self::assertCount(1, $page->filter('.flash-error'), $case);
        }

        $this->launch($good, ['HTTP_ORIGIN' => 'https://intruder.example']);
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    #[Group('ACMS-TGA-0005')]
    #[Group('ACMS-CORE-0173')]
    #[Group('ACMS-CORE-1281')]
    public function testConnectedPersonEntersAtOnceAndTakesPlaceOfAnotherLogin(): void
    {
        $this->sign();
        $user = $this->connected($this->record(self::PHONE));
        $another = $this->record('+7 900 444-55-66');
        $this->signIn('79004445566', self::PASSWORD);

        $this->launch($this->data());
        self::assertResponseRedirects(self::CABINET);
        self::assertSame([1, 0], [$this->logins($user), $this->logins($another)]);

        $this->launch($this->data());
        self::assertResponseRedirects(self::CABINET);
        self::assertSame(1, $this->logins($user), 'the login of the same person stays');

        $page = $this->arrive(self::CABINET);
        self::assertSame(self::CABINET, $page->filter('script[data-telegram-home]')->attr('data-telegram-home'));
        self::assertCount(1, $page->filter('.account'));
        self::assertCount(0, $page->filter('a[href*="logout"]'));
    }

    #[Group('ACMS-UI-0038')]
    #[Group('ACMS-CORE-1281')]
    public function testThemeOfTelegramOutweighsChoiceOfRecordAndLeavesNoSwitch(): void
    {
        $this->sign();
        $this->connected($this->record(self::PHONE)->setTheme(Theme::Light));
        $this->client->getCookieJar()->set(new BrowserCookie(Theme::COOKIE, Theme::Dark->value));

        $this->launch($this->data());
        $page = $this->arrive('/profile?tab=general');

        self::assertSame(Theme::Dark->value, $page->filter('html')->attr('data-theme'));
        self::assertCount(1, $page->filter('form[action="/profile/language"]'));
        self::assertCount(0, $page->filter('form[action="/profile/theme"]'));
    }

    #[Group('ACMS-TGA-0005')]
    #[Group('ACMS-CORE-0088')]
    public function testStoppedPersonIsRefused(): void
    {
        $this->sign();
        $this->connected($this->record(self::PHONE)->setStatus(Status::Archived));

        $this->launch($this->data());

        self::assertResponseRedirects('/login');
        self::assertCount(1, $this->client->followRedirect()->filter('.toast-error'));
    }

    #[Group('ACMS-TGA-0006')]
    #[Group('ACMS-CORE-0084')]
    #[Group('ACMS-CORE-1280')]
    public function testOwnAccountTakesTelegramAfterSignInAndDropsItInProfile(): void
    {
        $this->sign();
        $user = $this->record(self::PHONE);

        $this->launch($this->data());
        $start = $this->client->followRedirect();
        self::assertCount(0, $start->filter('form'), 'no registration — no account to create');

        $this->client->click($start->filter('a[data-telegram-link]')->link());
        $this->signIn('79001112233', self::PASSWORD);
        $this->client->submit($this->client->followRedirect()->filter(self::CONSENT)->form());
        self::assertResponseRedirects(self::CABINET);
        self::assertSame($user->getId(), $this->owner()?->getId());

        $contacts = $this->client->request('GET', '/profile?tab=contacts');
        self::assertStringContainsString('@johndoe', $contacts->text());

        $user = $this->reread($user);
        $password = $user->getPassword();
        $user->setPassword(null);
        $this->em->flush();
        $this->launch($this->data());
        $this->post('/profile/service/telegram');
        self::assertNotNull($this->owner(), 'the only way to sign in stays');

        $this->reread($user)->setPassword($password);
        $this->em->flush();
        $this->launch($this->data());
        $this->post('/profile/service/telegram');
        self::assertNull($this->owner());
    }

    #[Group('ACMS-TGA-0006')]
    #[Group('ACMS-CORE-0027')]
    public function testLaunchOfAnotherPersonInLiveLoginConnectsNothingWithoutConsent(): void
    {
        $this->sign();
        $this->record(self::PHONE);
        $this->signIn('79001112233', self::PASSWORD);
        $this->launch($this->data());

        $page = $this->client->request('GET', self::LINK);
        self::assertNull($this->owner(), 'opening the address alone connects nothing');
        self::assertCount(1, $page->filter(self::CONSENT));
        self::assertStringContainsString('@johndoe', $page->filter('.auth-container')->text());

        $this->client->request('POST', self::LINK);
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        self::assertNull($this->owner());
    }

    #[Group('ACMS-TGA-0007')]
    public function testRightToWriteIsAskedForBotOfNotices(): void
    {
        $this->sign();
        $asks = function (string $token, bool $writable): int {
            $this->configure(['bot.telegrambot.'.Switches::ENABLED => '1', 'bot.telegrambot.'.BotGateway::TOKEN => $token]);
            $this->launch($this->data($writable ? ['allows_write_to_pm' => true] : []));

            return $this->client->followRedirect()->filter('[data-telegram-write]')->count();
        };

        self::assertSame([1, 0, 0], [$asks(self::BOT.':token', false), $asks(self::BOT.':token', true), $asks('7000000000:token', false)]);
    }

    #[Group('ACMS-TGA-0009')]
    #[Group('ACMS-CORE-1281')]
    #[Group('ACMS-CORE-0028')]
    public function testFrameOfTelegramWebKeepsLoginAndOpensOtherSitesOutside(): void
    {
        $this->sign();
        $this->connected($this->record(self::PHONE));
        $this->configure([LatchService::SETTINGS.Switches::ENABLED => '1', LatchService::SETTINGS.LatchService::CLIENT => 'latch-client']);

        $this->launch($this->data());
        self::assertSame([Cookie::SAMESITE_LAX, false], $this->sessionCookie());
        self::assertStringNotContainsString('web.telegram.org', $this->policy(self::CABINET));
        $this->client->request('GET', '/login/latch');
        self::assertStringStartsWith(LatchService::AUTHORIZE, (string) $this->client->getResponse()->headers->get('Location'));

        $this->client->restart();
        $this->client->setServerParameters(['HTTPS' => 'on', 'HTTP_SEC_FETCH_DEST' => 'iframe']);
        self::assertStringContainsString('web.telegram.org', $this->policy(self::ADDRESS));
        $this->launch($this->data(), ['HTTP_ORIGIN' => 'https://localhost']);
        self::assertSame([Cookie::SAMESITE_NONE, true], $this->sessionCookie());
        self::assertStringContainsString('web.telegram.org', $this->policy(self::CABINET));

        $leave = $this->client->request('GET', '/login/latch');
        self::assertResponseIsSuccessful();
        self::assertStringStartsWith(LatchService::AUTHORIZE, (string) $leave->filter('a[data-telegram-leave]')->attr('href'));
    }

    #[Group('ACMS-TGA-0011')]
    #[Group('ACMS-TGA-0012')]
    #[Group('ACMS-TGA-0009')]
    public function testLaunchForAnotherSiteLeavesWithProfileTokenAndPalette(): void
    {
        $this->sign();
        $user = $this->connected($this->record(self::PHONE));
        $this->client->setServerParameters(['HTTPS' => 'on', 'HTTP_SEC_FETCH_DEST' => 'iframe']);
        $origin = ['HTTP_ORIGIN' => 'https://localhost'];
        $this->launch($this->data(), $origin);
        self::assertSame(1, $this->logins($user));

        $entry = self::ADDRESS.'?tgWebAppStartParam=';
        self::assertStringContainsString("form-action 'self' ".Neighbour::SITE.';', $this->policy($entry.Neighbour::START));
        self::assertStringContainsString("form-action 'self';", $this->policy($entry.'stranger_example'));

        $this->launch($this->data(start: Neighbour::START), $origin, ['bg_color' => '#17212b']);
        [$address, $fragment] = explode('#', (string) $this->client->getResponse()->headers->get('Location')) + [1 => ''];
        parse_str($fragment, $passed);
        self::assertSame(Neighbour::SITE.self::ADDRESS, $address);
        self::assertSame(['tgWebAppData' => '987654321 '.$address, 'tgWebAppThemeParams' => '{"bg_color":"#17212b"}'], $passed);
        self::assertSame(1, $this->logins($user));

        $this->launch($this->data(start: 'stranger_example'), $origin);
        self::assertResponseRedirects(self::CABINET);
    }

    #[Group('ACMS-TGA-0013')]
    #[Group('ACMS-TGA-0006')]
    public function testProfileOfAnotherSiteOpensAccountWithoutOwnBot(): void
    {
        $this->configure(['telegramapp.'.TelegramApp::BOT => '']);
        $this->client->request('GET', self::ADDRESS);
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);

        self::service(Neighbour::class)->shared = true;
        self::service(OpenPolicy::class)->registration = true;
        $this->launch('55 '.Neighbour::SITE.self::ADDRESS);
        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);

        $this->launch('55 http://localhost'.self::ADDRESS);
        self::assertResponseRedirects(self::START);
        $this->client->submit($this->client->followRedirect()->filter('form')->form());
        self::assertResponseRedirects(self::CABINET);
        self::assertNotNull($this->owner('55'));
    }

    #[Group('ACMS-TGA-0001')]
    public function testAddressLivesWithEnabledModule(): void
    {
        self::assertCount(1, $this->client->request('GET', self::ADDRESS)->filter('form[data-telegram-launch]'));

        $this->configure(['telegramapp.'.Switches::ENABLED => '0']);
        $this->client->request('GET', self::ADDRESS);
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    private function sign(): void
    {
        $pair = sodium_crypto_sign_keypair();
        $this->secret = sodium_crypto_sign_secretkey($pair);
        self::getContainer()->set(InitData::class, new InitData(self::service(Switches::class), sodium_bin2hex(sodium_crypto_sign_publickey($pair))));
    }

    /** @param array<string, mixed>|null $user */
    private function data(?array $user = [], string $bot = self::BOT, int $age = 0, ?string $start = null): string
    {
        $fields = ['auth_date' => (string) (now()->getTimestamp() - $age), 'chat_type' => 'sender']
            + (null === $start ? [] : ['start_param' => $start])
            + (null === $user ? [] : ['user' => json_encode(['id' => 987654321, 'first_name' => 'John', 'username' => 'johndoe'] + $user, \JSON_THROW_ON_ERROR)]);
        $lines = array_map(static fn (string $name, string $value): string => $name.'='.$value, array_keys($fields), $fields);
        $signature = sodium_crypto_sign_detached(implode("\n", [$bot.':WebAppData', ...$lines]), $this->secret);

        return http_build_query($fields).'&signature='.rtrim(strtr(base64_encode($signature), '+/', '-_'), '=');
    }

    /**
     * @param array<string, string> $server
     * @param array<string, string> $theme
     */
    private function launch(string $data, array $server = [], array $theme = []): Crawler
    {
        $fields = [EntryController::DATA => $data, EntryController::THEME => [] === $theme ? '' : json_encode($theme, \JSON_THROW_ON_ERROR)];

        return $this->client->request('POST', self::ADDRESS, $fields, server: $server + ['HTTP_ORIGIN' => 'http://localhost']);
    }

    private function connected(User $user): User
    {
        $this->em->persist(new ConnectedService($user, TelegramApp::SERVICE, '987654321', null));
        $this->em->flush();

        return $user;
    }

    private function owner(string $profile = '987654321'): ?User
    {
        return self::service(ConnectedServiceRepository::class)->profile(TelegramApp::SERVICE, $profile)?->getUser();
    }

    private function logins(User $user): int
    {
        return \count([...self::service(LoginRepository::class)->live($user)]);
    }

    /** @return array{?string, bool} */
    private function sessionCookie(): array
    {
        $name = $this->client->getRequest()->getSession()->getName();
        foreach ($this->client->getResponse()->headers->getCookies() as $cookie) {
            if ($name === $cookie->getName()) {
                return [$cookie->getSameSite(), $cookie->isPartitioned()];
            }
        }

        return self::fail('the response sets no session cookie');
    }

    private function policy(string $url): string
    {
        $this->client->request('GET', $url);

        return (string) $this->client->getResponse()->headers->get('Content-Security-Policy');
    }
}

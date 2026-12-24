# Sign-in through another service

English | [Русский](sign-in.ru.md)

This guide is for module developers. After it people will sign in to your site with an account they already have: in a social network, on the server of their company, in a messenger. You will also learn to fill in a form with the name and the email from such an account.

Modules for Yandex ID, VK ID, Sber ID and Telegram already exist, look for them in the "Extensions" section of the admin panel. If you haven't written a single module yet, start with [the first module](../module-development.md#your-first-module). It explains how to create a module, add texts and run tests, and this guide doesn't repeat that.

## Add a sign-in button

Suppose the employees of a company have accounts on its [Keycloak](https://www.keycloak.org) server and open mail and documents with them. They should get into your site with the same account.

Keycloak works by the OpenID Connect standard. Many other services follow it too, for example Google. For such a service take the code from this guide and change the addresses.

### 1. Create a module

Create the `acme/keycloak` module from the template, as in [the first module](../module-development.md#1-create-a-module-from-the-template). Name it `Company account`. The template creates a module that adds a feature to the site, so state in two places that this one signs people in.

In `modules/keycloak/src/KeycloakBundle.php` change what `kind()` returns:

```php
public static function kind(): Kind
{
    return CoreKind::Login;
}
```

In `modules/keycloak/composer.json` add a section after `require`. [Why it's needed](services.md#1-create-a-module):

```json
"provide": {
    "adzercms/login-implementation": "1.0.0"
},
```

### 2. Write the class of the service

Create `modules/keycloak/src/KeycloakLogin.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Keycloak;

use AdzerCMS\Contracts\Login\Authorization;
use AdzerCMS\Contracts\Login\Callback;
use AdzerCMS\Contracts\Login\Client;
use AdzerCMS\Contracts\Login\Exchange;
use AdzerCMS\Contracts\Login\LoginService;
use AdzerCMS\Contracts\Login\Profile;
use AdzerCMS\Contracts\Login\Redirects;
use AdzerCMS\Contracts\Module\Credentials;
use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Contracts\Setting\Guided;
use AdzerCMS\Contracts\Setting\Type;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

final readonly class KeycloakLogin implements LoginService, Guided
{
    private const REALM = 'realm';

    public function __construct(private Redirects $redirects)
    {
    }

    public function name(): TranslatableInterface
    {
        return t('keycloak.name');
    }

    public function color(): string
    {
        return '#1f5fa8';
    }

    public function credentials(): array
    {
        return [
            new Field(self::REALM, t('keycloak.setting.realm'), Type::Url, required: true),
            Client::Id->field(),
            Client::Secret->field(),
        ];
    }

    public function guide(): array
    {
        return [
            t('keycloak.guide.client'),
            t('keycloak.guide.redirect', ['url' => $this->redirects->uri($this)]),
            t('keycloak.guide.secret'),
            t('keycloak.guide.realm'),
        ];
    }

    public function authorization(Credentials $credentials): Authorization
    {
        return new Authorization($this->address($credentials, 'auth'), $credentials->get(Client::Id->value), 'openid email profile');
    }

    public function profile(Credentials $credentials, Callback $callback, Exchange $exchange): Profile
    {
        $token = $exchange->post($this->address($credentials, 'token'), [
            'grant_type' => 'authorization_code',
            'code' => $callback->code,
            'code_verifier' => $callback->secret,
            'redirect_uri' => $callback->redirect,
        ], Client::basic($credentials));

        $person = $exchange->claims(
            $token->text('id_token') ?? '',
            $this->address($credentials, 'certs'),
            $credentials->get(self::REALM),
            $credentials->get(Client::Id->value),
        );

        return new Profile(
            $person->text('sub') ?? '',
            email: $person->text('email'),
            firstName: $person->text('given_name'),
            lastName: $person->text('family_name'),
            account: $person->text('preferred_username'),
            emailVerified: '1' === $person->text('email_verified'),
        );
    }

    private function address(Credentials $credentials, string $action): string
    {
        return $credentials->get(self::REALM).'/protocol/openid-connect/'.$action;
    }
}
```

The site calls the class twice. When a person presses the button, `authorization()` tells where to send them. When Keycloak sends the person back, `profile()` finds out who has come.

- `authorization()` returns the address of the sign-in page of Keycloak, the ID of your site there and the list of data the site asks for
- `$callback` contains a one-time code. `profile()` exchanges it for a token with the data of the person. The site itself checks that the code was given to the same person who pressed the button
- `$exchange` sends the requests. When Keycloak doesn't answer within 15 seconds or refuses, the site returns the person to the sign-in page and shows the reason, so the module doesn't have to
- `claims()` checks the signature and the term of `id_token` and returns the data from it. Its arguments are the token, the address of the keys of Keycloak, the address of the realm and the ID of your site. The last two must match those in the token exactly. Without this check a token given to another site would open yours
- `text()` returns a field as a string, or `null` if the field is missing or empty. `true` becomes `'1'`. To read a field inside another one, list both: `text('user', 'email')`
- `emailVerified` is `true` only when the service has checked that the mailbox belongs to this person. Otherwise anyone could enter someone else's email in Keycloak and get into that person's account on your site. For a phone number there are `phone` and `phoneVerified`
- `account` is the name the person sees in the profile next to the service, `picture` is the address of the photo. All arguments of `Profile` except the first one are optional
- `Client::Id->field()` and `Client::Secret->field()` are ready-made fields "Application ID" and "Application secret" with texts
- `Redirects::uri()` returns the address where the service sends people back, for example `https://example.com/login/keycloak/callback`. Services accept only the addresses from their own settings, so show it in the steps of `guide()`

Put the logo of the service into `modules/keycloak/public/icon.svg`. The button shows only the logo, on the background from `color()`. A white logo suits most colors.

### 3. Write the texts

Add the texts to both translation files, `modules/keycloak/translations/messages+intl-icu.en.xlf` and `messages+intl-icu.ru.xlf`:

- `keycloak.name`: `Company account`
- `keycloak.setting.realm`: `Realm address`
- `keycloak.guide.client`: `In the Keycloak admin console open the realm of the company, go to “Clients” and press “Create client”. Enter any “Client ID”, press “Next” and turn “Client authentication” on`
- `keycloak.guide.redirect`: `Press “Next”, enter {url} into “Valid redirect URIs” and press “Save”`
- `keycloak.guide.secret`: `Copy “Client ID” into “Application ID”, then open the “Credentials” tab and copy “Client Secret” into “Application secret”`
- `keycloak.guide.realm`: `Open “Realm settings”, follow the link “OpenID Endpoint Configuration” and copy the value of “issuer” into “Realm address”`

### 4. Switch the module on

Add the package to the site:

```sh
composer require acme/keycloak:@dev
```

Write the name of the module in `.env`. If the variable already has other modules, add yours after a comma. The buttons stand in the same order:

```dotenv
LOGIN_MODULES=Keycloak
```

Open "Settings" in the admin panel. Under "Integrations", in the "Login service" group, choose "Company account". Follow the steps above the fields, fill the fields in, choose "On" in the "Active" field and save.

The button appears on the sign-in page and on the sign-up page. A person who has already signed in with a password can add the service in the profile: the "Connect" button is on the "Contacts" tab, under "Login methods".

### How the site finds the account

Suppose Anna presses the button for the first time.

- The site has an account with Anna's email, and Keycloak has verified the email. Anna gets into this account. Next time the site recognizes her by her Keycloak account, even if the email changes
- The site has an account with Anna's email, but Keycloak hasn't verified it. The site doesn't let Anna in and asks her to sign in with a password and connect the service in the profile
- The site has no account with Anna's email. If [visitors can sign up](users.md#let-visitors-sign-up), the site creates a customer account with the name and the verified email from Keycloak. If they can't, it refuses, as in the previous case

A phone number works the same way as an email. The site accepts only Russian phone numbers.

Administrators can use the button too. Create a user with the work email and the "Administrator" role in the "Users" section, and the first sign-in will connect Keycloak to this user.

### 5. Write a test

Check the rule that matters most: an email Keycloak hasn't verified must not become verified on the site. The test doesn't need Keycloak, it prepares the answers itself. Create `modules/keycloak/tests/KeycloakLoginTest.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Keycloak\Tests;

use Acme\Keycloak\KeycloakLogin;
use AdzerCMS\Contracts\Login\Answer;
use AdzerCMS\Contracts\Login\Callback;
use AdzerCMS\Contracts\Login\Exchange;
use AdzerCMS\Contracts\Login\Redirects;
use AdzerCMS\Contracts\Module\Credentials;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class KeycloakLoginTest extends TestCase
{
    #[TestWith([true])]
    #[TestWith([false])]
    public function testEmailIsVerifiedOnlyWhenKeycloakSaysSo(bool $verified): void
    {
        $exchange = $this->createStub(Exchange::class);
        $exchange->method('post')->willReturn(new Answer(['id_token' => 'signed']));
        $exchange->method('claims')->willReturn(new Answer(['sub' => '42', 'email' => 'anna@company.example', 'email_verified' => $verified]));

        $profile = (new KeycloakLogin($this->createStub(Redirects::class)))->profile(
            new Credentials(['realm' => 'https://sso.company.example/realms/company', 'client_id' => 'site', 'client_secret' => 'secret']),
            new Callback('code', 'state', 'secret', 'https://site.example/login/keycloak/callback', []),
            $exchange,
        );

        self::assertSame(['42', 'anna@company.example', $verified], [$profile->id, $profile->email, $profile->emailVerified]);
    }
}
```

Tell the site about the tests of the new module, [as you did for the first one](../module-development.md#9-write-a-test), and run `vendor/bin/adzercms-check`. It names the packages to add to `require` of the module: `symfony/translation` and `symfony/translation-contracts`.

### If your service works differently

- There is no `id_token`. Request the profile with the access token: `$exchange->get($address, ['Authorization' => 'Bearer '.$token->text('access_token')])`. Examples are [Yandex ID](../../packages/yandex-id/src/YandexIdService.php) and [VK ID](../../packages/vk-id/src/VkIdService.php)
- The service adds its own parameter to the return address. Read it with `$callback->parameter('device_id')`, as the VK ID module does
- The service needs more parameters in the address of the sign-in page. Pass them to `Authorization` in `parameters`
- The service doesn't support PKCE. Pass `pkce: false` and don't send `code_verifier`. If the service returns `nonce` in `id_token`, also pass `nonce: true` and compare this field with `$callback->secret` yourself
- The service accepts requests only with a certificate. Add a [field of the `Type::Container` type](data.md#add-settings-of-other-types) to `credentials()`, and `$exchange` will send the certificate with every request. An example is [Sber ID](../../packages/sber-id/src/SberIdService.php)
- The service checks passports of people, as banks do. Implement `Attesting` instead of `LoginService`: it has the same methods and tells other modules that the service has confirmed the identity of the customer
- You refuse a person yourself, for example a dismissed employee. Throw `new LoginFailed(t('keycloak.dismissed'))` in `profile()`, and the person will see this text on the sign-in page

## Fill in a form from an account

Suppose the `Hours` module has a page where a visitor books a visit and types a name and an email. Employees will press a button and get both fields filled in. They don't have to sign in to your site for that.

Create `modules/hours/src/VisitorProfile.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours;

use Acme\Hours\Controller\VisitController;
use AdzerCMS\Contracts\Login\LoginListener;
use AdzerCMS\Contracts\Login\Profile;
use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Login\Authorizations;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final readonly class VisitorProfile implements LoginListener
{
    private const STATE = 'hours.visitor.state';
    private const PROFILE = 'hours.visitor.profile';

    public function __construct(private Authorizations $authorizations, private UrlGeneratorInterface $urls)
    {
    }

    public function ask(string $service, Request $request): string|Refusal
    {
        $address = $this->authorizations->authorize($service, $request);
        if (\is_string($address)) {
            $request->getSession()->set(self::STATE, $this->authorizations->state($request));
        }

        return $address;
    }

    public function entered(string $service, Profile $profile, Request $request): ?Response
    {
        $session = $request->getSession();
        if ($session->remove(self::STATE) !== $request->query->getString('state')) {
            return null;
        }
        $session->set(self::PROFILE, $profile);

        return new RedirectResponse($this->urls->generate(VisitController::PAGE));
    }

    public function of(Request $request): ?Profile
    {
        $profile = $request->getSession()->get(self::PROFILE);

        return $profile instanceof Profile ? $profile : null;
    }
}
```

- `ask()` returns the address of the sign-in page of the service, or a `Refusal` with the reason if the service is switched off
- The site calls `entered()` every time a person comes back from any service, before signing them in. If the method returns a response, the site opens it and doesn't sign the person in. If it returns `null`, the sign-in goes on as usual
- `state` is different for every trip to the service. By it `entered()` tells visitors of the form from people who are signing in

Create `modules/hours/src/Controller/VisitController.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours\Controller;

use Acme\Hours\VisitorProfile;
use AdzerCMS\Contracts\Refusal;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class VisitController extends AbstractController
{
    public const PAGE = 'hours_visit';

    #[Route('/hours/visit', name: self::PAGE, methods: ['GET'])]
    public function page(Request $request, VisitorProfile $visitor): Response
    {
        return $this->render('@Hours/visit.html.twig', ['profile' => $visitor->of($request)]);
    }

    #[Route('/hours/visit/fill', name: 'hours_visit_fill', methods: ['GET'])]
    public function fill(Request $request, VisitorProfile $visitor): Response
    {
        $address = $visitor->ask('keycloak', $request);
        if ($address instanceof Refusal) {
            $this->addFlash('error', $address->reason);

            return $this->redirectToRoute(self::PAGE);
        }

        return $this->redirect($address);
    }
}
```

`'keycloak'` is the name of the login module in lowercase. To show a button for every service that is switched on, take the list from `Authorizations::enabled()`: its keys are such names, and its values have the `name()` and `color()` methods.

The template is `modules/hours/templates/visit.html.twig`:

```twig
{% extends '@Design/layout.html.twig' %}

{% block title %}{{ 'hours.visit.title'|trans }}{% endblock %}

{% block page %}
{% embed '@Theme/_section.html.twig' with {heading: 'hours.visit.title'|trans, level: 1} %}
    {% block content %}
        <p><a class="button secondary" href="{{ path('hours_visit_fill') }}">{{ 'hours.visit.fill'|trans }}</a></p>
        <form method="post">
            {{ csrf_field() }}
            <label>{{ 'hours.visit.name'|trans }}<input type="text" name="name" value="{{ profile.firstName ?? '' }}"></label>
            <label>{{ 'hours.visit.email'|trans }}<input type="email" name="email" value="{{ profile.email ?? '' }}"></label>
        </form>
    {% endblock %}
{% endembed %}
{% endblock %}
```

Add the texts: `hours.visit.title` is `Book a visit`, `hours.visit.fill` is `Fill in from the company account`, `hours.visit.name` is `Name`, `hours.visit.email` is `Email`. Open `/hours/visit` and press the button: after Keycloak you will see the same page with both fields filled in.

If the visitor changes their mind and presses "Cancel" at the service, `entered()` isn't called. The visitor gets to the sign-in page with the message "Company account did not confirm the sign-in".

## Open the account area in a messenger

Suppose customers write to the bot of your company in the MAX messenger. They will press a button in the chat, and the account area will open right there, without a password. For Telegram the [`telegram-app`](../modules.md#open-the-account-in-telegram) module does this. For MAX you will write the `acme/max-app` module, named `Account in MAX`.

When a customer presses the button, the messenger opens a page of your site and passes a line with the ID and the name of the customer. The line is signed with the token of the bot. Your module checks the signature and signs the customer in.

### 1. Describe the app

Create `modules/max-app/src/MaxApp.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\MaxApp;

use AdzerCMS\Contracts\Login\MiniApp;
use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Contracts\Setting\Type;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

final readonly class MaxApp implements MiniApp
{
    public const SERVICE = 'maxbot';
    public const TOKEN = 'token';

    public function service(): string
    {
        return self::SERVICE;
    }

    public function name(): TranslatableInterface
    {
        return t('maxapp.name');
    }

    public function credentials(): array
    {
        return [new Field(self::TOKEN, t('maxapp.setting.token'), Type::Secret, required: true)];
    }
}
```

- `service()` returns the name under which the site remembers that the customer has connected MAX. The `max-bot` module, which sends notifications, uses the name `maxbot`. With the same name a customer who has opened the account area starts to get notifications from the bot too
- `name()` is the name in the profile, on the "Contacts" tab, under "Login methods". The customer can disconnect MAX there

### 2. Check the signature

Create `modules/max-app/src/LaunchData.php`. The rules of the signature are in [the documentation of MAX](https://dev.max.ru/docs/webapps/validation):

```php
<?php

declare(strict_types=1);

namespace Acme\MaxApp;

use AdzerCMS\Contracts\Login\Answer;
use AdzerCMS\Contracts\Login\Profile;
use AdzerCMS\Core\Module\Switches;

use function Symfony\Component\Clock\now;

final readonly class LaunchData
{
    private const LIFETIME = 3600;

    public function __construct(private Switches $switches)
    {
    }

    public function profile(string $data): ?Profile
    {
        $app = $this->switches->first(MaxApp::class);
        parse_str($data, $fields);
        $fields = array_filter($fields, \is_string(...));
        if (null === $app || !$this->signed($fields, $app[1]->get(MaxApp::TOKEN))) {
            return null;
        }
        if ((int) ($fields['auth_date'] ?? 0) < now()->getTimestamp() - self::LIFETIME) {
            return null;
        }

        $user = new Answer((array) json_decode($fields['user'] ?? '', true));
        $id = $user->text('id');

        return null === $id ? null : new Profile(
            $id,
            firstName: $user->text('first_name'),
            lastName: $user->text('last_name'),
            account: trim($user->text('first_name').' '.$user->text('last_name')),
            picture: $user->text('photo_url'),
        );
    }

    /** @param array<array-key, string> $fields */
    private function signed(array $fields, string $token): bool
    {
        $signature = $fields['hash'] ?? '';
        unset($fields['hash']);
        ksort($fields, \SORT_STRING);
        $lines = array_map(static fn (int|string $name, string $value): string => $name.'='.$value, array_keys($fields), $fields);

        return hash_equals(hash_hmac('sha256', implode("\n", $lines), hash_hmac('sha256', $token, 'WebAppData', true)), $signature);
    }
}
```

- `Switches::first()` returns the module with its filled-in fields, or `null` while the module is switched off
- Data older than an hour isn't accepted. Without a limit a line that someone copied once would open the account area forever

### 3. Let the customer in

Create `modules/max-app/src/Controller/EntryController.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\MaxApp\Controller;

use Acme\MaxApp\LaunchData;
use Acme\MaxApp\MaxApp;
use AdzerCMS\Contracts\Login\Profile;
use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Login\ConnectedServices;
use AdzerCMS\Core\Repository\ConnectedServiceRepository;
use AdzerCMS\Core\Security\CsrfGuard;
use AdzerCMS\Core\Security\Entry;
use AdzerCMS\Core\Session\Embedded;
use AdzerCMS\Core\Ui\Entries;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

#[Route('/max-app')]
final class EntryController extends AbstractController
{
    public const PAGE = 'max_app';
    public const OPEN = 'max_app_open';
    private const PROFILE = 'max_app.profile';

    public function __construct(private readonly ConnectedServices $services)
    {
    }

    #[Route('', name: self::PAGE, methods: ['GET'])]
    public function page(): Response
    {
        return $this->render('@MaxApp/entry.html.twig', ['refused' => null]);
    }

    #[Route('', name: self::OPEN, defaults: [CsrfGuard::OWN => true], methods: ['POST'])]
    public function open(Request $request, LaunchData $data, ConnectedServiceRepository $connected, Security $security, Entry $entry, #[CurrentUser] ?User $user): Response
    {
        $profile = $data->profile($request->request->getString('data'));
        if (null === $profile || $request->getSchemeAndHttpHost() !== $request->headers->get('Origin')) {
            return $this->refused(t('maxapp.refused'));
        }

        if (null !== $user) {
            $security->logout(false);
        }
        Embedded::open($request, MaxApp::SERVICE);

        if (null === $connected->profile(MaxApp::SERVICE, $profile->id)) {
            $request->getSession()->set(self::PROFILE, $profile);

            return $this->redirectToRoute('max_app_connect');
        }

        $entered = $this->services->enter(MaxApp::SERVICE, $profile);

        return $entered instanceof User ? $entry->open($entered) : $this->refused($entered->reason);
    }

    #[Route('/connect', name: 'max_app_connect', methods: ['GET'])]
    #[IsGranted(Role::USER)]
    public function connect(Request $request, Entries $entries, #[CurrentUser] User $user): Response
    {
        $profile = $request->getSession()->remove(self::PROFILE);
        $refusal = $profile instanceof Profile ? $this->services->link($user, MaxApp::SERVICE, $profile) : null;
        if (null !== $refusal) {
            $this->addFlash('error', $refusal->reason);
        }

        return $this->redirect($entries->home());
    }

    private function refused(TranslatableInterface $reason): Response
    {
        return $this->render('@MaxApp/entry.html.twig', ['refused' => $reason], new Response(status: Response::HTTP_FORBIDDEN));
    }
}
```

- The first time the site doesn't know whose MAX account this is. `connect()` is open only to those who have signed in, so the customer sees the usual sign-in page, signs in or signs up, and `link()` connects MAX to the account. After that `open()` signs the customer in at once
- `Embedded::open()` tells the site that the pages are opened inside a messenger. The site hides "Log out" and the choice of the theme. In your own templates the `embedded()` function returns `true`
- The page is opened by the messenger, so there is no token of the site in the form. `CsrfGuard::OWN` switches the check of the token off, and the comparison with `Origin` replaces it: other sites can't send this form
- `enter()` can also create an account with one press, without a password. Don't call it for an unknown profile without a question: a customer who already has an account would get a second one. The `telegram-app` module shows [a page with two buttons](../../packages/telegram-app/templates/start.html.twig) for this

### 4. Pass the data to the site

MAX puts the data after `#` in the address, and browsers don't send this part to the site. The template `modules/max-app/templates/entry.html.twig` contains a form for it:

```twig
{% extends '@Theme/base.html.twig' %}

{% block title %}{{ 'maxapp.name'|trans }}{% endblock %}

{% block shell %}
{% if refused %}
<p class="flash flash-error">{{ refused|trans }}</p>
{% else %}
<form method="post" data-max-app><input type="hidden" name="data"></form>
<script type="module" src="{{ asset('bundles/maxapp/app.js') }}"></script>
{% endif %}
{% endblock %}
```

The script `modules/max-app/public/app.js` fills the form in and sends it:

```js
const form = document.querySelector('form[data-max-app]');
form.elements.data.value = new URLSearchParams(location.hash.slice(1)).get('WebAppData') ?? '';
form.submit();
```

In a browser MAX opens the site in a frame, and by default the site can't be opened in frames of other sites. Allow it for MAX in `modules/max-app/src/MaxFrame.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\MaxApp;

use Acme\MaxApp\Controller\EntryController;
use AdzerCMS\Contracts\Ui\ContentSource;
use AdzerCMS\Core\Session\Embedded;
use Symfony\Component\HttpFoundation\Request;

final class MaxFrame implements ContentSource
{
    public function sources(Request $request): array
    {
        $entry = \in_array($request->attributes->get('_route'), [EntryController::PAGE, EntryController::OPEN], true);

        return $entry || Embedded::framed($request) ? [self::FRAME_ANCESTORS => ['https://web.max.ru']] : [];
    }
}
```

If your messenger tells the page its colors, repaint the account area to match. Write `light` or `dark` into the `theme` cookie and set the [color variables](page-elements.md#your-own-styles) in the style of the `html` tag. An example is [the script of `telegram-app`](../../packages/telegram-app/public/app.js).

### 5. Switch it on

Add the texts: `maxapp.name` is `MAX`, `maxapp.setting.token` is `Bot token`, `maxapp.refused` is `Open your account with the button in the chat with the bot in MAX`. Run `vendor/bin/adzercms-check`, and it names the packages for `require` of the module. Add `adzercms/cabinet-implementation` and `adzercms/theme-implementation` to them yourself: the check doesn't look into templates and doesn't know that the module needs the account area.

Then connect the module:

1. Run `composer require acme/max-app:@dev` and add `MaxApp` to `MODULES` in `.env`.
2. In the settings of the site open "Account in MAX", paste the token of the bot, choose "On" in the "Active" field and save.
3. On the [MAX platform for partners](https://business.max.ru/self) open the settings of the bot and paste the address `https://<site domain>/max-app` into the field for the link of the mini app. The site must have HTTPS.

Open the chat with the bot and press the button. A test without the messenger signs the data itself, `modules/max-app/tests/EntryTest.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\MaxApp\Tests;

use Acme\MaxApp\MaxApp;
use AdzerCMS\Core\Repository\ConnectedServiceRepository;
use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\SchemaTestCase;
use Symfony\Component\HttpFoundation\Response;

final class EntryTest extends SchemaTestCase
{
    use Accounts;
    use Configuration;

    private const TOKEN = 'bot-token';

    protected function setUp(): void
    {
        parent::setUp();
        $this->configure(['maxapp.enabled' => '1', 'maxapp.token' => self::TOKEN]);
    }

    public function testCustomerSignsInOnceAndThenTheAccountOpensAtOnce(): void
    {
        $customer = $this->record('+7 900 111-22-33');

        $this->launch(self::TOKEN);
        self::assertResponseRedirects('/max-app/connect');
        $this->client->loginUser($customer);
        $this->client->followRedirect();
        self::assertResponseRedirects('/cabinet');
        self::assertArrayHasKey(MaxApp::SERVICE, self::service(ConnectedServiceRepository::class)->of($customer));

        $this->client->getCookieJar()->clear();
        $this->launch(self::TOKEN);
        self::assertResponseRedirects('/cabinet');
    }

    public function testDataSignedByAnotherBotIsRefused(): void
    {
        $this->launch('another-token');

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    private function launch(string $token): void
    {
        $fields = ['auth_date' => (string) time(), 'user' => '{"id":42,"first_name":"Anna"}'];
        $lines = "auth_date={$fields['auth_date']}\nuser={$fields['user']}";
        $fields['hash'] = hash_hmac('sha256', $lines, hash_hmac('sha256', $token, 'WebAppData', true));

        $this->client->request('POST', '/max-app', ['data' => http_build_query($fields)], server: ['HTTP_ORIGIN' => 'http://localhost']);
    }
}
```

## Share one Telegram bot between several sites

Suppose a company has a separate site in every city and one Telegram bot. A bot opens only one address, so it belongs to the main site. The customer follows the link `https://t.me/acme_bot?startapp=kazan`, Telegram opens the main site, and the main site passes the customer on to the site in Kazan.

Install [`telegram-app`](../modules.md#open-the-account-in-telegram) on all these sites, and put the same class on each of them, for example `modules/hours/src/SharedBot.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours;

use AdzerCMS\Contracts\Login\Profile;
use AdzerCMS\Contracts\Login\ProfileReceiver;
use AdzerCMS\Contracts\Login\ProfileSender;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

use function Symfony\Component\Clock\now;

final readonly class SharedBot implements ProfileSender, ProfileReceiver
{
    private const BOT = 'https://t.me/acme_bot';
    private const SITES = ['kazan' => 'https://kazan.example', 'perm' => 'https://perm.example'];
    private const LIFETIME = 60;

    public function __construct(
        #[Autowire(env: 'SHARED_BOT_SECRET')]
        private string $secret,
        #[Autowire(env: 'default::SHARED_BOT_SITE')]
        private ?string $site,
        private CacheItemPoolInterface $cache,
    ) {
    }

    public function site(string $start): ?string
    {
        return self::SITES[$start] ?? null;
    }

    public function token(Profile $profile, string $address): string
    {
        return JWT::encode([
            'aud' => $address,
            'exp' => now()->getTimestamp() + self::LIFETIME,
            'jti' => bin2hex(random_bytes(16)),
            'profile' => $profile,
        ], $this->secret, 'HS256');
    }

    public function link(): ?string
    {
        return null === $this->site ? null : self::BOT.'?startapp='.$this->site;
    }

    public function profile(string $token, string $address): ?Profile
    {
        try {
            $sent = JWT::decode($token, new Key($this->secret, 'HS256'));
        } catch (\UnexpectedValueException|\DomainException) {
            return null;
        }

        $used = $this->cache->getItem('shared_bot.'.$sent->jti);
        if ($address !== $sent->aud || $used->isHit()) {
            return null;
        }
        $this->cache->save($used->set(true)->expiresAfter(2 * self::LIFETIME));

        return new Profile(...(array) $sent->profile);
    }
}
```

The main site uses the methods of `ProfileSender`:

- `site()` receives the word after `startapp=` and returns the address of the site. If it returns `null`, the main site opens its own account area
- `token()` packs the profile of the customer. `$address` is the page of the other site that will receive it

The site in a city uses the methods of `ProfileReceiver`:

- `profile()` unpacks the profile. The token works only for its own address, for a minute and once. Otherwise anyone who has got hold of the token would get into the account of the customer
- `link()` returns the link to the bot. The settings page of `telegram-app` shows it to the owner of the site, and the bot ID there becomes optional

Then set the sites up:

1. On every site add the empty line `SHARED_BOT_SECRET=` to `.env`, and in `.env.local` write the secret after it. The secret is a random line of at least 32 characters, the same on all sites.
2. In `.env.local` of the site in Kazan add `SHARED_BOT_SITE=kazan`. The main site doesn't have this line.
3. In [@BotFather](https://t.me/BotFather) open the settings of the mini app and switch "Same-Origin Restriction" off. Otherwise Telegram doesn't answer the pages of the sites in the cities, and its "Back" button doesn't work there.

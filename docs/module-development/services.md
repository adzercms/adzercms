# Connect an outside service

English | [Русский](services.ru.md)

Instructions for connecting a service that AdzerCMS has no module for: an SMS company, a captcha, an analytics counter, a PDF converter. You need to know PHP and Symfony and have [the first module](../module-development.md): how to create a module, add texts and run tests isn't repeated here.

First look through the "Extensions" section of the admin panel: the module you need may already exist.

## Find your service

The site talks to all services of one kind in the same way. When the owner replaces one SMS company with another, sign-up, orders and mailings keep working, only the module changes. For this to work, the module implements the interface of its kind:

| What the service does | Interface | `kind()` returns | Variable in `.env` | Example |
|---|---|---|---|---|
| sends SMS | [`SmsGateway`](../../packages/contracts/src/Notice/SmsGateway.php) | `CoreKind::Sms` | `SMS_MODULES` | [`sms-pilot`](../../packages/sms-pilot/src) |
| tells people from robots | [`CaptchaService`](../../packages/contracts/src/Captcha/CaptchaService.php) | `CoreKind::Captcha` | `CAPTCHA_MODULES` | [`turnstile`](../../packages/turnstile/src) |
| counts visits | [`Counter`](../../packages/contracts/src/Analytics/Counter.php) | `CoreKind::Analytics` | `ANALYTICS_MODULES` | [`google-analytics`](../../packages/google-analytics/src) |
| turns HTML into PDF | [`Pdf`](../../packages/contracts/src/Ui/Pdf.php) | `CoreKind::Pdf` | `PDF_MODULE` | [`dompdf`](../../packages/dompdf/src) |
| [signs people in](sign-in.md) | [`LoginService`](../../packages/contracts/src/Login/LoginService.php) | `CoreKind::Login` | `LOGIN_MODULES` | [`yandex-id`](../../packages/yandex-id/src) |
| [sends messages from a bot](notifications.md#connect-the-bot-of-another-messenger) | [`BotGateway`](../../packages/contracts/src/Notice/BotGateway.php) | `CoreKind::Bot` | `BOT_MODULES` | [`telegram-bot`](../../packages/telegram-bot/src) |
| accepts payments | [`AcquiringService`](../../packages/payments/src/Acquiring/AcquiringService.php) | `PaymentKind::Acquiring` | `PAYMENT_MODULE` | [`yookassa`](../../packages/yookassa/src) |
| reports money received on the bank account | [`BankService`](../../packages/invoices/src/BankService.php) | `BankKind::Bank` | `BANK_MODULE` | [`tbank-business`](../../packages/tbank-business/src) |
| finds a company by its tax number | [`DirectoryService`](../../packages/organizations/src/DirectoryService.php) | `DirectoryKind::Directory` | `DIRECTORY_MODULES` | [`dadata`](../../packages/dadata/src) |
| [delivers push notifications](mobile-app.md#connect-another-push-service) | [`PushDelivery`](../../packages/mobile/src/PushDelivery.php) | `PushKind::Delivery` | `PUSH_MODULE` | [`expo`](../../packages/expo/src) |
| [tells open pages about changes](realtime.md#connect-another-real-time-server) | [`RealtimeHub`](../../packages/realtime/src/RealtimeHub.php) | `HubKind::Hub` | `HUB_MODULE` | [`centrifugo`](../../packages/centrifugo/src) |

The last five interfaces belong to the `payments`, `invoices`, `organizations`, `mobile` and `realtime` modules, so add the package of that module to `require` of yours. `AcquiringService`, `BankService` and `PushDelivery` take the fields for the keys from `settingFields()`, as [the first module](../module-development.md#add-a-setting) does. The name of such a field consists of the kind, the module and the field itself, for example `payment.yookassa.shop_id`.

Your service may be of none of these kinds, for example a CRM that must receive every order. Then write a usual module, like `Hours`, and call the service from it. The page shouldn't make people wait for the answer of the service: see [Data from an outside service](page-elements.md#data-from-an-outside-service).

## Send SMS through another company

The example is Pigeon, a made-up SMS company. Take the real addresses and answers from the documentation of your service.

### 1. Create a module

Create the `acme/pigeon` module from the template, as in [the first module](../module-development.md#create-the-module). Name it `Pigeon SMS`. The template creates a module that adds a feature to the site, so state in two places that this one sends SMS.

In `modules/pigeon/src/PigeonBundle.php` change what `kind()` returns:

```php
public static function kind(): Kind
{
    return CoreKind::Sms;
}
```

In `modules/pigeon/composer.json` add a section after `require`:

```json
"provide": {
    "adzercms/sms-implementation": "1.0.0"
},
```

Modules that can't work without SMS require `adzercms/sms-implementation`, and this section tells Composer that your package will do. `1.0.0` is the version of the AdzerCMS interfaces, not of your module, so leave it as it is when you release new versions. Without the section the site won't build: `module package acme/pigeon does not provide adzercms/sms-implementation of its kind`.

### 2. Write the code that sends a message

Create `modules/pigeon/src/PigeonGateway.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Pigeon;

use AdzerCMS\Contracts\Module\Credentials;
use AdzerCMS\Contracts\Notice\SmsFailed;
use AdzerCMS\Contracts\Notice\SmsGateway;
use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Contracts\Setting\Guided;
use AdzerCMS\Contracts\Setting\Type;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

use function Symfony\Component\Translation\t;

final readonly class PigeonGateway implements SmsGateway, Guided
{
    private const API = 'https://api.pigeon.example';
    private const TOKEN = 'token';
    private const SENDER = 'sender';

    public function __construct(private HttpClientInterface $http)
    {
    }

    public function credentials(): array
    {
        return [
            new Field(self::TOKEN, t('pigeon.setting.token'), Type::Secret, required: true),
            new Field(self::SENDER, t('pigeon.setting.sender')),
        ];
    }

    public function guide(): array
    {
        return [t('pigeon.guide.token'), t('pigeon.guide.sender')];
    }

    public function send(Credentials $credentials, string $phone, string $text): void
    {
        $this->request($credentials, 'POST', '/messages', [
            'json' => ['to' => $phone, 'from' => $credentials->get(self::SENDER), 'text' => $text],
        ]);
    }

    public function contract(Credentials $credentials): array
    {
        $account = $this->request($credentials, 'GET', '/account');

        return ['id' => (string) $account['contract'], 'balance' => (string) $account['balance']];
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array<string, mixed>
     */
    private function request(Credentials $credentials, string $method, string $path, array $options = []): array
    {
        try {
            $response = $this->http->request($method, self::API.$path, [
                'auth_bearer' => $credentials->get(self::TOKEN),
                'max_duration' => 15,
            ] + $options);
            $status = $response->getStatusCode();
            $answer = $response->toArray(false);
        } catch (ExceptionInterface $failure) {
            throw new SmsFailed($failure->getMessage(), previous: $failure);
        }

        return $status < 400 ? $answer : throw new SmsFailed(\sprintf('Pigeon refused with code %d: %s', $status, $answer['error'] ?? ''));
    }
}
```

- `credentials()` lists the fields the administrator fills in. The site adds the "Active" switch to them. While a `required` field is empty, the site treats the module as switched off
- `guide()` returns the steps that explain where to get the keys. The site shows them above the fields
- `send()` receives the filled-in fields, the phone number and the finished text. The number contains only digits and starts with the country code: `79991234567`
- If Pigeon hasn't accepted the message, `send()` throws `SmsFailed`. Its text gets into the journal of messages, so put the answer of the service there, but not the token. An exception of another class breaks the page a person has opened, so the code also catches the errors of the HTTP client
- `max_duration` limits the request to 15 seconds: while the message is being sent, a person waits for the page to open
- `contract()` returns details of your contract with the company, and the `mailing` module shows them to the administrator. It knows the keys `id`, `name`, `email`, `phone`, `balance` and `senders`. If the service doesn't give such details, return an empty array

A module can have only one class with `credentials()`. If Pigeon also offers a messenger bot, write a second module for it.

### 3. Write the texts

Add the texts to both translation files, `modules/pigeon/translations/messages+intl-icu.en.xlf` and `messages+intl-icu.ru.xlf`:

- `pigeon.setting.token`: `API token`
- `pigeon.setting.sender`: `Sender name`
- `pigeon.guide.token`: `Open https://pigeon.example/settings, press “New token” and copy the token into “API token”`
- `pigeon.guide.sender`: `Open https://pigeon.example/senders and copy an approved name into “Sender name”. If the field is empty, Pigeon sends messages under its own name`

The administrator may see the site of the service for the first time. Give the full address of the page, call the buttons and the fields what the screen calls them, and make every action a separate step.

### 4. Switch the module on

Add the package to the site:

```sh
composer require acme/pigeon:@dev
```

Write the name of the module in `.env`:

```dotenv
SMS_MODULES=Pigeon
```

If the variable already names another module, put yours first: when both are switched on, the first one sends the messages.

Open "Settings" in the admin panel. Under "Integrations", in the "SMS gateway" group, choose "Pigeon SMS". The steps from `guide()` stand above the fields. Enter the token, choose "On" in the "Active" field and save. The same from the console:

```sh
printf '%s' "$PIGEON_TOKEN" | bin/console adzercms:setting sms.pigeon.token --stdin
bin/console adzercms:setting sms.pigeon.enabled 1
```

The name of a setting consists of the kind, the module and the field.

Now open your profile, add a phone number on the "Contacts" tab, and the site will send a code to it. If the message didn't come, look for the reason in the admin panel, under "Notices", on the "Journal" tab. The `mailing` module adds this section. With the made-up address from the example the journal says `Could not resolve host: api.pigeon.example`. The "Refresh" button there calls `contract()` and shows the balance.

### 5. Write a test

A test shouldn't send real messages. Give the class an HTTP client that answers instead of the service, `modules/pigeon/tests/PigeonGatewayTest.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Pigeon\Tests;

use Acme\Pigeon\PigeonGateway;
use AdzerCMS\Contracts\Module\Credentials;
use AdzerCMS\Contracts\Notice\SmsFailed;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;

final class PigeonGatewayTest extends TestCase
{
    public function testMessageGoesToService(): void
    {
        $answer = new JsonMockResponse(['id' => 42]);

        $this->send($answer);

        self::assertSame('https://api.pigeon.example/messages', $answer->getRequestUrl());
        self::assertSame('{"to":"79991234567","from":"HOURS","text":"Code 1234"}', $answer->getRequestOptions()['body']);
    }

    public function testRefusalReachesTheJournal(): void
    {
        $this->expectExceptionObject(new SmsFailed('Pigeon refused with code 402: no money left'));

        $this->send(new JsonMockResponse(['error' => 'no money left'], ['http_code' => 402]));
    }

    private function send(JsonMockResponse $answer): void
    {
        (new PigeonGateway(new MockHttpClient($answer)))
            ->send(new Credentials(['token' => 'secret', 'sender' => 'HOURS']), '79991234567', 'Code 1234');
    }
}
```

Tell the site about the tests of the new module, [as you did for the first one](../module-development.md#write-a-test), and run `vendor/bin/adzercms-check`. It names the packages to add to `require` of the module: `symfony/http-client-contracts` and `symfony/translation`.

## Add a captcha

The example is Google reCAPTCHA, it keeps robots from signing up and sending requests. The captcha will appear in all forms open to everyone: sign-up, password recovery, requests, orders in the shop.

Create the `acme/recaptcha` module. Its `kind()` returns `CoreKind::Captcha`, `provide` contains `adzercms/captcha-implementation`, and the class is in `modules/recaptcha/src/RecaptchaService.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Recaptcha;

use AdzerCMS\Contracts\Captcha\CaptchaService;
use AdzerCMS\Contracts\Captcha\Key;
use AdzerCMS\Contracts\Captcha\Size;
use AdzerCMS\Contracts\Setting\Guided;

use function Symfony\Component\Translation\t;

final readonly class RecaptchaService implements CaptchaService, Guided
{
    public function credentials(): array
    {
        return [Key::Site->field(), Key::Secret->field()];
    }

    public function guide(): array
    {
        return [t('recaptcha.guide.site'), t('recaptcha.guide.keys')];
    }

    public function script(string $onload): string
    {
        return 'https://www.google.com/recaptcha/api.js?render=explicit&onload='.$onload;
    }

    public function api(): string
    {
        return 'grecaptcha';
    }

    public function sizes(): array
    {
        return [new Size(304, 78, 'normal'), new Size(164, 144, 'compact')];
    }

    public function origins(): array
    {
        return ['https://www.google.com', 'https://www.gstatic.com'];
    }

    public function field(): string
    {
        return 'g-recaptcha-response';
    }

    public function verifier(): string
    {
        return 'https://www.google.com/recaptcha/api/siteverify';
    }

    public function payload(string $token, string $ip): array
    {
        return ['response' => $token, 'remoteip' => $ip];
    }

    public function accepted(array $answer): bool
    {
        return true === ($answer['success'] ?? null);
    }

    public function secretRefused(int $status, array $answer): null
    {
        return null;
    }
}
```

- `credentials()` returns two ready-made fields, "Site key" and "Secret key". Both are required, and their texts are already translated
- `script()` returns the address of the script of the service. The script must not draw the captcha by itself. When it's ready, it calls the function whose name is in `$onload`
- `api()` is the name of the JavaScript object the script creates. The site calls its `render()` method for every form
- `sizes()` lists the sizes of the captcha, the widest first: the width and the height in pixels and the name the service gives to the size. The site takes the first size that fits the form, passes its name to `render()` as `size` and keeps the place free until the service draws, so the page doesn't jump. If the captcha adjusts to the width of the form by itself, leave out the names and list the widths where its height changes
- `origins()` lists the sites the captcha loads its scripts, styles and frames from. The browser blocks all others
- `field()` is the name of the form field where the captcha puts the answer of the visitor
- `verifier()` is the address where the site sends this answer for a check. The request contains the secret key in the `secret` field and everything that `payload()` returns
- `accepted()` receives the reply of the service and returns `true` if the visitor has passed
- `secretRefused()` helps the administrator notice a wrong secret key. When the settings page opens, the site sends the service an answer that is wrong on purpose and passes the reply to this method. Return `true` if the service doesn't know the key, `false` if it does, and `null` if you can't tell. reCAPTCHA replies the same with any key, so here the method always returns `null`

Add the package, write `CAPTCHA_MODULES=Recaptcha` in `.env` and enter the keys in the settings. For a try, take [the keys Google gives for tests](https://developers.google.com/recaptcha/docs/faq): with them any answer passes. The settings page shows the captcha under the fields, just as visitors see it. With the test keys it also warns that the service passes any answer.

- If the service doesn't reply, nobody can send a form: the site answers "Confirm that you are not a robot". Switch the module off, and the forms will work without a captcha
- To protect a form of your own module, print `{{ form_guard() }}` in it, and in the controller call `AdzerCMS\Core\Ui\PublicForm::refusal($request, 'pigeon')`. The method returns the reason if the visitor hasn't passed the captcha or has sent the form more than 5 times in 10 minutes. The second argument is any name of the form

## Count visits

The example is the GoatCounter counter. Create the `acme/goatcounter` module. Its `kind()` returns `CoreKind::Analytics`, `provide` contains `adzercms/analytics-implementation`, and the class is in `modules/goatcounter/src/GoatCounter.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Goatcounter;

use AdzerCMS\Contracts\Analytics\Counter;
use AdzerCMS\Contracts\Module\Credentials;
use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Contracts\Ui\ContentSource;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

final readonly class GoatCounter implements Counter
{
    public function name(): TranslatableInterface
    {
        return t('goatcounter.name');
    }

    public function credentials(): array
    {
        return [new Field('code', t('goatcounter.setting.code'), required: true)];
    }

    public function entry(): string
    {
        return 'acme/goatcounter';
    }

    public function settings(Credentials $credentials): array
    {
        return ['address' => 'https://'.rawurlencode($credentials->get('code')).'.goatcounter.com/count'];
    }

    public function origins(): array
    {
        return [
            ContentSource::SCRIPT => ['https://gc.zgo.at'],
            ContentSource::CONNECT => ['https://*.goatcounter.com'],
            ContentSource::IMG => ['https://*.goatcounter.com'],
        ];
    }
}
```

The counter itself is started by a script, `modules/goatcounter/public/counter.js`:

```js
export default ({address}) => {
    const script = document.createElement('script');
    script.async = true;
    script.src = 'https://gc.zgo.at/count.js';
    script.dataset.goatcounter = address;
    document.head.append(script);
};
```

Give the script a name in the file `modules/goatcounter/importmap.php`:

```php
<?php

return [
    'acme/goatcounter' => ['path' => 'bundles/goatcounter/counter.js'],
];
```

- `entry()` returns the name of the script from `importmap.php`. In `path`, the name of the module after `bundles/` is in lowercase
- `settings()` returns the values the script receives. Any visitor can see them in the code of the page, so don't pass secret keys
- `origins()` lists the sites that the counter loads its scripts and pictures from and sends data to. [All the constants](page-elements.md#scripts-and-content-from-other-sites)
- `name()` returns the name for the notice at the bottom of the page: "The site uses cookies for visit statistics: GoatCounter"

Add the package, write `ANALYTICS_MODULES=Goatcounter` in `.env`, enter the code of the site and switch the module on. The code is the first part of your address in GoatCounter: `demo` in `demo.goatcounter.com`. Several counters can work at the same time.

Open the site in a private window: the site doesn't count administrators and robots. The page loads `count.js`. On your computer the browser console says `goatcounter: not counting because of: localhost`. So the counter is connected, and it will start counting when the site has a real address.

### Show the visits in the admin panel

If the service gives out statistics through an API, show them on the home page of the admin panel. Write a class with the `AdzerCMS\Contracts\Analytics\Traffic` interface, and the "Traffic" tab appears there with the number of visitors, visits and views by days, weeks or months.

- `available()` returns `true` when the administrator has filled in everything the API needs. The filled-in fields are returned by `AdzerCMS\Core\Module\Switches::first(GoatCounter::class)`: the first element is the counter, the second is its `Credentials`. If the counter is switched off, the method returns `null`
- `report()` receives the first and the last day and a step, and returns a `Report`: the numbers for the whole period, the numbers for each step and the day the statistics start from. Ask the service for the total separately, don't add up the steps: a person who came on Monday and on Tuesday is one visitor of the week
- If the service has refused, return an `AdzerCMS\Contracts\Refusal` with the reason. The administrator will see it instead of the table

A complete example is [the report of Yandex Metrica](../../packages/yandex-metrika/src/YandexMetrikaTraffic.php). If several modules have a report, the tab shows the first one available.

## Create PDF files another way

Invoices and [documents of other modules](pdf.md) are turned into PDF by the `dompdf` module. Dompdf doesn't support flexbox and grid, and WeasyPrint does. Create the `acme/weasyprint` module. Its `kind()` returns `CoreKind::Pdf`, `provide` contains `adzercms/pdf-implementation`, and the class is in `modules/weasyprint/src/WeasyPrint.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Weasyprint;

use AdzerCMS\Contracts\Ui\Pdf;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\Process\Process;

#[AsAlias]
final readonly class WeasyPrint implements Pdf
{
    public function file(string $html): string
    {
        return (new Process(['weasyprint', '--allowed-protocols', 'data', '-', '-'], input: $html))->mustRun()->getOutput();
    }
}
```

- `file()` receives the HTML of the document and returns the content of the PDF file
- `#[AsAlias]` makes this class the converter of the site
- The site puts pictures right into the HTML, so the converter needs neither the network nor the disk. `--allowed-protocols data` forbids both: if a customer slips the address of a file on your server into a document, that file won't get into the PDF. WeasyPrint has this option since version 68

Install WeasyPrint on the server and write `PDF_MODULE=Weasyprint` in `.env` instead of `Dompdf`: a site has only one converter. This module has no settings.

## Let other developers connect services to your module

The example: the `Hours` module shows public holidays, and sites in different countries take them from different calendars. Describe what a calendar must be able to do, and anyone will be able to write a module for theirs.

Describe the new kind of modules in `modules/hours/src/HolidayKind.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours;

use AdzerCMS\Contracts\Module\Kind;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

enum HolidayKind: string implements Kind
{
    case Calendar = 'HOLIDAY_MODULES';

    public function key(): string
    {
        return 'holiday';
    }

    public function label(): TranslatableInterface
    {
        return t('hours.holiday_kind');
    }

    public function environment(): string
    {
        return $this->value;
    }

    public function single(): bool
    {
        return false;
    }
}
```

Name the kind in `modules/hours/src/HoursBundle.php`:

```php
public static function kinds(): array
{
    return [HolidayKind::Calendar];
}
```

The interface of a calendar is `modules/hours/src/HolidayCalendar.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours;

use AdzerCMS\Contracts\Module\Credentials;
use AdzerCMS\Contracts\Module\Switchable;

interface HolidayCalendar extends Switchable
{
    /** @return array<string, string> */
    public function days(Credentials $credentials, int $year): array;
}
```

Your module asks the calendar the owner has switched on, `modules/hours/src/HolidayCalendars.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours;

use AdzerCMS\Core\Module\Switches;

final readonly class HolidayCalendars
{
    public function __construct(private Switches $switches)
    {
    }

    /** @return array<string, string> */
    public function days(int $year): array
    {
        $chosen = $this->switches->first(HolidayCalendar::class);
        if (null === $chosen) {
            return [];
        }
        [$calendar, $credentials] = $chosen;

        return $calendar->days($credentials, $year);
    }
}
```

- `HOLIDAY_MODULES` is the variable in `.env` where the owner lists the calendars
- `key()` gets into names: the package of a calendar provides `adzercms/holiday-implementation`, and its settings are called `holiday.<module>.<field>`. Neither the key nor the variable may match those of another kind
- `label()` is the heading above the calendars in the settings, for example "Holiday calendar"
- `single()` returns `true` if only one module of the kind can work on a site
- `Switchable` gives a calendar the `credentials()` method. The site draws its fields and the switch by itself, as it did for Pigeon
- `Switches::first()` returns the first module that is switched on together with its filled-in fields, or `null` if there is none. `Switches::enabled()` returns all of them

The author of a calendar adds `acme/hours` to `require`, returns `HolidayKind::Calendar` from `kind()` and implements `HolidayCalendar`. When you change this interface later, [other people's modules may break](../module-development.md#dependencies).

# Show data in a mobile app and send push notifications

English | [Русский](mobile-app.ru.md)

This guide is for module developers. You need it if the site has a mobile app or is about to get one. The app will show the opening hours from the site. When the administrator adds a short day, everyone who has the app will get a notification on the phone.

AdzerCMS doesn't make the app itself. It gives the app the data of the site and sends the notifications, and the screens are up to the people who write the app.

The example continues the short days from [Settings, tables and scheduled tasks](data.md#keep-records-in-your-own-table).

## 1. Give the data to the app

Install the module that answers the app:

```sh
composer require adzercms/mobile
```

In the `.env` file add `Mobile` to `MODULES`:

```dotenv
MODULES=Hours,Mobile
```

In `modules/hours/composer.json`, add a line to `require` and run `composer update acme/hours`:

```json
"adzercms/mobile": "^1.0",
```

The module has a table for the phones that will get notifications. Create it in the database:

```sh
APP_ENV=dev bin/console doctrine:migrations:migrate
```

Create `modules/hours/src/AppHours.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours;

use Acme\Hours\Entity\ShortDay;
use Acme\Hours\Repository\ShortDayRepository;
use AdzerCMS\Mobile\Section;

final readonly class AppHours implements Section
{
    public function __construct(private HoursSettings $settings, private ShortDayRepository $days)
    {
    }

    public function data(): array
    {
        $lines = $this->settings->lines();
        if ([] === $lines) {
            return [];
        }

        return [
            'lines' => $lines,
            'short_days' => array_map(static fn (ShortDay $day): array => [
                'day' => $day->getDay()->format('Y-m-d'),
                'hours' => $day->getHours(),
            ], $this->days->upcoming()),
        ];
    }
}
```

The site finds this class by the `Section` interface and calls `data()` each time the app requests the data. A module has one such class, so return everything the app needs from it. Return an empty array when there is nothing to show: here it's when the administrator hasn't entered the opening hours yet.

Open `http://127.0.0.1:8080/api/mobile`. This is the address the app will request:

```json
{
  "sections": {
    "hours": {
      "lines": ["Mon–Fri 10:00–20:00", "Sat 11:00–18:00"],
      "short_days": [{"day": "2026-12-31", "hours": "10:00–15:00"}]
    }
  }
}
```

`hours` is the name of your module in lowercase. If other modules have data for the app, their sections stand next to it. The browser may show `\u2013` instead of a dash. JSON writes it this way, and the app turns it back into a dash.

Before you give the address to the developers of the app, check three things:

- There is nothing personal in the answer. The app requests it without signing in, so anyone can open this address in a browser
- You are happy with the names. People update apps when they like, and next year some phones will still have today's version. If you rename `short_days`, the short days disappear from these phones. Later you can add new names, but don't change or remove the old ones
- Texts from the translation files are strings. Get them with `trans()` of `TranslatorInterface`: `t()` returns an object, and the app would receive `{}`. The site chooses the language by the `Accept-Language` header, so the app has to send the language of the phone in it

## 2. Connect the push service

The site doesn't send notifications to phones directly. It passes them to Expo, and Expo passes them to Google and Apple, which show them on the phone. Expo is free and works with apps written in React Native that use the `expo-notifications` library. If your app gets notifications in another way, [connect its service](#connect-another-push-service).

Install the module:

```sh
composer require adzercms/expo
```

In the `.env` file choose it as the push service:

```dotenv
PUSH_MODULE=Expo
```

Open "Settings" in the admin panel and choose "Expo" in the "Push delivery" group. The steps above the field explain where to get the access token. Enter it and save.

## 3. Let the app subscribe

Expo gives each phone a token, a string like `ExponentPushToken[…]`. The site has to know the token to send a notification to this phone. The [Expo guide](https://docs.expo.dev/push-notifications/push-notifications-setup/) shows how the app asks the person for permission and gets the token. After that the app sends the token to the site:

```js
await fetch('https://company.example/api/mobile/token', {
  method: 'POST',
  headers: {'Content-Type': 'application/json'},
  body: JSON.stringify({token}),
});
```

The app should do this at every launch. A token may change, and the site deletes the tokens of phones that Expo can no longer reach. A token the site already has isn't saved twice.

The site answers with a code:

- 204: the site has saved the token
- 422: the string isn't an Expo token, or the site has no push service or access token yet
- 429: more than five tokens have come from this IP address in ten minutes. This happens when many people use the same Wi-Fi. The app doesn't have to do anything, it will send the token at the next launch

A phone can't open the site on your computer. While you are testing, send the token yourself. The example app from the Expo guide shows its token on the screen, copy it into the command:

```sh
curl -i -H 'Content-Type: application/json' -d '{"token": "ExponentPushToken[…]"}' http://127.0.0.1:8080/api/mobile/token
```

## 4. Send a notification

Change `modules/hours/src/ShortDays.php`. The constructor gets three more services:

```php
use AdzerCMS\Core\Setting\Language;
use AdzerCMS\Mobile\Push;
use Symfony\Contracts\Translation\TranslatorInterface;
```

```php
public function __construct(
    private ShortDayRepository $days,
    private EntityManagerInterface $em,
    private TranslatorInterface $translator,
    private Language $language,
    private Push $push,
) {
}
```

At the end of `save()`, after `flush()`, announce the day if it's a new one:

```php
if (null === $record) {
    $this->announce($date, $hours);
}

return null;
```

Add the method that sends the notification:

```php
private function announce(\DateTimeImmutable $day, string $hours): void
{
    $language = $this->language->instance();

    $this->push->send(
        $this->translator->trans('hours.title', locale: $language),
        $this->translator->trans('hours.short_day.notice', ['day' => $day, 'hours' => $hours], locale: $language),
        ['screen' => 'hours'],
    );
}
```

- The first two arguments are the title and the text. All phones get the same text, so take the language of the site from `Language::instance()`. Without it the text would be in the language of the administrator who has added the day
- The third argument is data for the app, the person doesn't see it. The values are strings, numbers or `true` and `false`. By `screen` the app knows what to open when the person taps the notification. The Expo guide shows [how the app receives this data](https://docs.expo.dev/push-notifications/receiving-notifications/)
- `send()` doesn't make the administrator wait: the notifications leave after the page has been sent to the browser, or when the console command ends

A notification goes to all phones with the app. You can't send it to one customer, because the site doesn't know whose phone a token belongs to. To write to one customer, use [email and bots](notifications.md).

Now add a day in "Short days" in the admin panel. The phone shows "Opening hours" and "December 31: 10:00–15:00".

If there is no notification, look in `var/log/dev.log`:

- `Push delivery failed: Expo refused send with 401 AUTHENTICATION_ERROR`. The access token in the settings is wrong
- There is no request to `exp.host` after you've added the day. The site has no tokens. Send the token again and check that the answer is 204
- There is a request, and it's answered with 200. Expo has accepted the notification, but Google or Apple may have refused it. Expo knows the answer 15 minutes later. On a server the site asks for it by itself. On your computer wait 15 minutes, run `APP_ENV=dev bin/console adzercms:mobile` and look for `Push notifications refused` with the reason. `InvalidCredentials` means that you haven't given Expo the keys of Google or Apple for your app. The other reasons are in [the documentation of Expo](https://docs.expo.dev/push-notifications/sending-notifications/#push-receipt-errors)

On a server the errors are in `var/log/prod-<date>.log`.

## 5. Write a test

The test needs neither a phone nor Expo: `mobile` comes with a replacement for tests, `Courier`, which remembers the notifications. Tell the site where to find it: add a line to `autoload-dev` in `composer.json` of the site and run `composer dump-autoload`:

```json
"AdzerCMS\\Mobile\\Tests\\": "vendor/adzercms/mobile/tests/"
```

Create `modules/hours/tests/AppHoursTest.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours\Tests;

use Acme\Hours\HoursSettings;
use AdzerCMS\Core\Setting\Settings;
use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\Browser;
use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\Mobile\Message;
use AdzerCMS\Mobile\Tests\Fixture\Courier;

final class AppHoursTest extends SchemaTestCase
{
    use Accounts;
    use Browser;

    protected function setUp(): void
    {
        parent::setUp();
        self::mockTime('2026-12-24');
        [$lines] = self::service(HoursSettings::class)->settingFields();
        self::service(Settings::class)->save($lines, 'Mon–Fri 10:00–20:00');
    }

    public function testAppGetsHoursAndNewShortDay(): void
    {
        $this->client->jsonRequest('POST', '/api/mobile/token', ['token' => 'courier:phone']);
        $this->admin();
        $this->post('/admin/hours/short-days/new', ['day' => '2026-12-31', 'hours' => '10:00–15:00']);

        self::assertEquals([
            [['courier:phone'], new Message('Opening hours', 'December 31: 10:00–15:00', ['screen' => 'hours'])],
        ], self::service(Courier::class)->sent);

        $this->client->request('GET', '/api/mobile');

        self::assertJsonStringEqualsJsonString(
            '{"sections": {"hours": {"lines": ["Mon–Fri 10:00–20:00"], "short_days": [{"day": "2026-12-31", "hours": "10:00–15:00"}]}}}',
            (string) $this->client->getResponse()->getContent(),
        );
    }
}
```

`Courier` accepts any token that starts with `courier:`. Each entry of `sent` is a list of tokens and the message they have got.

## If the module can work without the app

The opening hours are useful on a site without an app too. If you don't want every site with your module to enable `Mobile`, move `adzercms/mobile` from `require` to `require-dev` for the tests and add it to `suggest`:

```json
"require-dev": {
    "adzercms/mobile": "^1.0"
},
"suggest": {
    "adzercms/mobile": "the mobile app of the site shows the opening hours and announces short days"
},
```

On a site without this package there is no `Section` interface, and the site can't load `AppHours`. In `modules/hours/src/HoursBundle.php`, add `'../src/AppHours.php'` to the list in `exclude()` and make a service of this class only when the interface exists:

```php
use AdzerCMS\Mobile\Section;
```

```php
if (interface_exists(Section::class)) {
    $container->services()->set(AppHours::class)->autowire()->autoconfigure();
}
```

In `modules/hours/src/ShortDays.php`, make `Push` optional. When the site has no `Mobile`, the constructor gets `null`, and the day is saved without a notification:

```php
private ?Push $push = null,
```

```php
$this->push?->send(
```

## Connect another push service

Suppose your app is written without Expo and gets notifications straight from Google. The app sends the site the token it has got from Google, and the `expo` module answers 422 to such a token.

Create a module for the service like [the module for SMS](services.md#1-create-a-module). Its `kind()` returns `PushKind::Delivery`, `provide` contains `adzercms/push-implementation`, `require` contains `adzercms/mobile`. Write the name of the module in `PUSH_MODULE` instead of `Expo`. The module needs one class, take [`packages/expo/src/ExpoPush.php`](../../packages/expo/src/ExpoPush.php) as an example. It implements [`PushDelivery`](../../packages/mobile/src/PushDelivery.php):

- `settingFields()` returns the fields for the keys of the service. The administrator sees them in the settings
- `ready()` returns `false` until the keys are entered. Meanwhile the site neither saves tokens nor sends notifications
- `accepts()` receives a string from the app and tells whether it looks like a token of your service. Anyone can send a string to this address, and the site saves only those you accept
- `portion()` returns the number of phones the service takes in one request. If it's 100 and the site has 250 tokens, the site calls `send()` three times
- `send()` receives a list of tokens and a `Message` with the title, the text and the data. It returns `Tickets`
- `receipts()` receives the receipts from `send()` 15 minutes later or more and returns `Receipts`. If the service has no receipts, return an empty `new Receipts()`

A receipt is the number by which you can ask the service later whether the notification has reached Google or Apple. `Tickets` has three fields:

- `receipts`: the receipts of the notifications the service has accepted, the key is the token
- `gone`: the tokens of phones the service can no longer reach, for example because the app has been deleted. The site deletes these tokens too
- `refusals`: the reasons why the service hasn't accepted a notification, the key is the token. The site writes them to the log

`Receipts` has `gone` and `refusals` too, with receipts in place of tokens, and `delivered`, a list of receipts of the notifications that have been passed on. If the service doesn't know the answer yet, leave the receipt out: the site asks about it again, for a day at most.

If the service doesn't answer or refuses the whole request, throw `PushFailed` with the reason. The site writes the reason to the log and goes on with the next tokens. Set a timeout for the request: the administrator doesn't wait for it, but the PHP process is busy until it ends.

# Notifications and bots

English | [Русский](notifications.ru.md)

This guide is for module developers. You will send customers and administrators a notification from your module, deliver notifications through a service of your choice, answer messages that people write to the bot of the company and learn what a module for another messenger consists of.

The examples continue the `Hours` module from [Writing a module](../module-development.md) and use the short days from [Keep records in your own table](data.md#keep-records-in-your-own-table).

## Send a notification

The administrator adds short days to the list long before they come and then forgets about them. Let the site remind the administrators the day before, at noon.

You write one notification, and the site chooses the way for each person: a bot in a messenger, SMS or email. So first set up at least one of them, for example [mail](../installation.md#first-settings).

### 1. Name the event

Create `modules/hours/src/HoursEvent.php`, a list of all the occasions on which your module writes to people. For now there is one:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours;

use AdzerCMS\Contracts\Notice\Event;

enum HoursEvent: string implements Event
{
    case ShortDay = 'hours.event.short_day';

    public function key(): string
    {
        return $this->value;
    }

    public function template(): string
    {
        return match ($this) {
            self::ShortDay => '@Hours/notice/short_day',
        };
    }

    public function awaited(): bool
    {
        return false;
    }
}
```

- `key()` returns the name of the event. It is also the key of a translation: the administrator sees this text in the journal of notifications
- `template()` returns the path to the templates without the end of the file name
- `awaited()` returns `true` if the person is waiting for the message right now, for example has just paid and expects a receipt. The administrator can set quiet hours in "Settings", "Mail and notices". The site puts notifications aside until these hours end, and an awaited one goes at once

### 2. Write the templates

There are two of them. The short text for messengers and SMS is `modules/hours/templates/notice/short_day.txt.twig`:

```twig
{{ 'hours.event.short_day'|trans }}. {{ 'hours.short_day.notice'|trans({day: day.day, hours: day.hours}) }}
```

The email is `modules/hours/templates/notice/short_day.html.twig`:

```twig
{% extends '@Core/notice/_layout.html.twig' %}
{% import '@Core/notice/_macros.html.twig' as mail %}

{% block title %}{{ 'hours.event.short_day'|trans }}{% endblock %}

{% block text %}
{{ 'hours.short_day.notice'|trans({day: day.day, hours: day.hours}) }}
{{ url('hours_admin_short_days') }}
{% endblock %}

{% block content %}
<p>{{ 'hours.short_day.notice'|trans({day: day.day, hours: day.hours}) }}</p>
{{ mail.button(url('hours_admin_short_days'), 'hours.short_day.title'|trans) }}
{% endblock %}
```

- `title` is the heading of the email, `content` is its body with the logo and the colors of the site around it, `text` is the same email without markup for mail programs that don't show HTML
- The subject of the email is the name of the site and the heading. The `subject` block sets another one
- The person sees the same notification in the account area, in the "Notifications" section: the core takes the `title` and `content` blocks for it. Put what only the email needs, such as the "Open the account" button or a line about the attached file, into the `letter` block
- `mail.button()` draws a button. Make links with `url()` and not with `path()`: a link in an email needs the domain
- Both templates also get the `user` variable, the person the notification goes to
- The site translates the texts into the language this person has chosen in the profile

Add the text of `hours.event.short_day` to the translation files: `Tomorrow is a short day`.

### 3. Send it

Write a command that runs [on a schedule](data.md#run-code-on-a-schedule), `modules/hours/src/Command/RemindCommand.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours\Command;

use Acme\Hours\HoursEvent;
use Acme\Hours\Repository\ShortDayRepository;
use AdzerCMS\Contracts\Schedule\Scheduled;
use AdzerCMS\Core\Notice\Notifier;
use AdzerCMS\Core\Repository\UserRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

use function Symfony\Component\Clock\now;

#[AsCommand(name: 'hours:remind', description: 'Reminds the administrators that tomorrow is a short day')]
#[Scheduled('0 12 * * *')]
final class RemindCommand
{
    public function __construct(
        private readonly ShortDayRepository $days,
        private readonly UserRepository $users,
        private readonly Notifier $notifier,
    ) {
    }

    public function __invoke(OutputInterface $output): int
    {
        $day = $this->days->findOneBy(['day' => now()->modify('tomorrow')]);
        if (null !== $day) {
            $notices = $this->notifier->each($this->users->admins(), HoursEvent::ShortDay, ['day' => $day], 'hours '.$day->getId());
            $output->writeln(\sprintf('reminders: %d', \count($notices)));
        }

        return Command::SUCCESS;
    }
}
```

`each()` takes the people, the event, the variables for the templates and the subject of the notification, here the word `hours` and the number of the day. The same event about the same subject reaches a person once a day, even if the command runs twice. Start the subject with the name of your module.

Add tomorrow to the short days in the admin panel and run `APP_ENV=dev bin/console hours:remind`. The command answers `reminders: 1`, and the administrator gets an email with the subject "Tomorrow is a short day" after the name of the site. Run the command again, and it answers `reminders: 0`.

If the `mailing` module is on, everything the site has sent is in the "Notices" section, on the "Journal" tab: who the message went to, its text and the reason if it hasn't been delivered.

### 4. Test it

The `Delivery` class of the core turns mail on in a test and catches the emails, `modules/hours/tests/RemindTest.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours\Tests;

use Acme\Hours\Entity\ShortDay;
use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\Delivery;
use AdzerCMS\Core\Tests\SchemaTestCase;

final class RemindTest extends SchemaTestCase
{
    use Accounts;
    use Configuration;
    use Delivery;

    public function testAdministratorIsRemindedOnceTheDayBefore(): void
    {
        self::mockTime('2026-12-30 12:00');
        $this->configure(self::MAIL);
        $this->admin()->setEmail('admin@company.example');
        $this->em->persist(new ShortDay(new \DateTimeImmutable('2026-12-31'), '10:00–15:00'));
        $this->em->flush();

        self::command('hours:remind')->execute([]);
        self::command('hours:remind')->execute([]);

        self::assertEmailCount(1);
        self::assertStringContainsString('December 31: 10:00–15:00', $this->letterText());
    }
}
```

## Choose who gets the notification

All the methods below belong to `AdzerCMS\Core\Notice\Notifier`:

- `notify($user, $event, $context)` writes to one person, for example to the customer whose order is ready
- `each($users, $event, $context)` writes to several people. `UserRepository::admins()` returns all the administrators
- `message($user, $subject, $text)` sends a text that a person has typed, such as a message of the administrator to a customer. It needs neither an event nor templates
- `notifyMail($user, $event, $context, [new Attachment('act.pdf', 'application/pdf', $pdf)])` always sends an email, here with a [PDF document](pdf.md): SMS and messengers don't take files. This method doesn't need the `.txt.twig` template
- `mail($address, $event, $context)` writes to an email address if the person has no account on the site, as a guest who has placed an order. If there is an account, pass the person as `user`: the email goes to the given address, and the notification appears in the account area too. If the site has several addresses, pass the record the email is about as `subject`, here the order. The email then goes in the language of the address where the order was placed, and its links lead there. The class of the record implements `AdzerCMS\Core\Site\ZonedRecord`, and `getZone()` returns the key of the address, `null` for the main one
- `contact($contact, $event, $context)` sends SMS to a phone number or an email to an email address, whatever the person has entered. It suits confirmation codes: it works during quiet hours and even if the person has turned SMS or email off in the profile

What to remember when you send a notification:

- Send it after you have saved the record. If the saving fails, a sent message can't be taken back. When the site saves the record after your code has run, [leave the message for later](#tell-about-a-record-the-site-hasnt-saved-yet)
- The site sends the message at once, and the page waits for the mail server or the messenger. If there are hundreds of recipients, write to them from a scheduled command and not from a page
- The last arguments of `notify()`, `each()`, `notifyMail()` and `mail()` are `item`, the subject of the notification, and `window`, a date. With `item` alone the notification goes once a day. To send it only once ever, pass a date that doesn't change as `window`, for example the date of the order. Without `item` it goes every time
- Wrap a code, a password or a link that opens something without signing in: `['code' => new Secret($code)]`, the class is `AdzerCMS\Core\Notice\Secret`. The person gets the code, the journal shows dots instead of it, the account area doesn't show such a message at all, and quiet hours don't hold it back
- The methods return a `Notice`, and `getStatus()` tells whether the message has been sent. `null` means that nobody has been written to: the person has no suitable contact or has already got this notification. `each()` returns a list of such objects

The site tries the ways in this order: bots, the ways added by modules, SMS, email. It takes the first one that is set up on the site and connected by the person. If the service refuses, the message goes the next way. The person turns off unwanted ways in "Profile", on the "Notices" tab. The notification appears in the account area in any case, even with all the ways turned off.

### Tell about a record the site hasn't saved yet

Suppose you give the customer a gift code for a published review. When the administrator presses "Publish", the site first calls [your listener of the `Decided` event](moderation.md#act-on-a-decision-in-another-module) and then saves the review and the gift together. If the saving fails, there is no gift, and a message sent from the listener has already promised it.

Pass the message to `AdzerCMS\Core\Notice\LateNotices`: the site sends it once the gift is saved. Create `modules/hours/src/ReviewGift.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours;

use Acme\Hours\Entity\Gift;
use Acme\Hours\Entity\Review;
use AdzerCMS\Core\Moderation\Decided;
use AdzerCMS\Core\Moderation\Decision;
use AdzerCMS\Core\Notice\LateNotices;
use AdzerCMS\Core\Notice\Notifier;
use AdzerCMS\Core\Notice\Secret;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

final readonly class ReviewGift
{
    public function __construct(
        private EntityManagerInterface $em,
        private LateNotices $notices,
        private Notifier $notifier,
    ) {
    }

    #[AsEventListener]
    public function give(Decided $decided): void
    {
        $review = $decided->subject;
        if (!$review instanceof Review || Decision::Published !== $review->getDecision()) {
            return;
        }

        $customer = $review->getAuthor();
        if (null !== $this->em->getRepository(Gift::class)->findOneBy(['customer' => $customer])) {
            return;
        }

        $gift = new Gift($customer, bin2hex(random_bytes(4)));
        $this->em->persist($gift);
        $this->notices->about([$gift], function (array $gifts): void {
            $this->notifier->notify($gifts[0]->getCustomer(), HoursEvent::Gift, ['code' => new Secret($gifts[0]->getCode())]);
        });
    }
}
```

`Gift` is a table of your module with the customer and the code, made like [the table of short days](data.md#keep-records-in-your-own-table). `HoursEvent::Gift` is one more event with two templates, as in steps 1 and 2 above.

- The first argument of `about()` is a list of the records your listener has just created, all of the same class. The second one is a function that sends the message
- The site calls the function when the administrator already sees the next page, so nobody waits for the mail server. In a command it does so when the command has finished
- The function gets the same records, read from the database again. If none of them has been saved, the site doesn't call it
- Don't pass a record that existed before the event. It stays in the database even if its change hasn't been saved, so the message goes anyway
- Do the same in listeners of [the order events](../../packages/shop/docs/extending.md#order-events) and of `AdzerCMS\Balance\BalanceCrediting`, which comes when a payment tops up the balance
- If a test calls the listener without opening a page, call `self::service(LateNotices::class)->release()` after it, and the messages go

## Send advertising

On short days the company gives everyone 20% off. Let the site tell the customers about it the day before.

News of a discount is advertising, and in many countries emails and messages with it go only to people who have agreed to them. The others see the discount only in the account area, in the "Notifications" section. The site asks for the consent itself: in the sign-up form, in the order form of the shop and in "Profile", on the "Notices" tab. Your module only says what it's going to send and which messages are advertising.

### 1. Say what you are going to send

Create `modules/hours/src/ShortDayOffers.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours;

use AdzerCMS\Contracts\Notice\Advertiser;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

final class ShortDayOffers implements Advertiser
{
    public function advertises(): TranslatableInterface
    {
        return t('hours.advertises');
    }
}
```

Add the text of `hours.advertises` to the translation files: `discounts on short days`. Open the sign-up page, and the form has a new mark: "Receive advertising messages: discounts on short days. The mark is consent to the use of my contacts for them". If several modules send advertising, there is still one mark, and it lists the texts of all of them.

If the administrator can turn the discounts off in the settings of your module, return `null` while they're off. Otherwise the site asks people for a consent that nobody needs.

### 2. Mark the event as advertising

In `modules/hours/src/HoursEvent.php` replace the `Event` interface with `Advertising`:

```php
use AdzerCMS\Contracts\Notice\Advertising;
```

```php
enum HoursEvent: string implements Advertising
```

Add the event with the path to its templates and one more method:

```php
case Discount = 'hours.event.discount';
```

```php
self::Discount => '@Hours/notice/discount',
```

```php
public function advertising(): bool
{
    return self::Discount === $this;
}
```

The method returns `true` for the events the site sends only to people who have agreed. The reminder to the administrators isn't advertising, so everyone still gets it.

Add the text of `hours.event.discount`, `20% off tomorrow`, and write two templates, `discount.txt.twig` and `discount.html.twig`, in the same way as [for the reminder](#2-write-the-templates). Don't put a link for refusing into them: the site adds "Unsubscribe from advertising" to every such message itself, and the mail program shows its own button next to the email.

### 3. Tell all the customers

Create `modules/hours/src/Command/AdvertiseCommand.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours\Command;

use Acme\Hours\HoursEvent;
use Acme\Hours\Repository\ShortDayRepository;
use AdzerCMS\Contracts\Schedule\Scheduled;
use AdzerCMS\Core\Account\AdvertisingConsent;
use AdzerCMS\Core\Account\ContactKind;
use AdzerCMS\Core\Entity\Notice;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Notice\Notifier;
use AdzerCMS\Core\Notice\Rounds;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

use function Symfony\Component\Clock\now;

#[AsCommand(name: 'hours:advertise', description: 'Tells the customers about the discount of a short day')]
#[Scheduled('0 12-20 * * *')]
final class AdvertiseCommand
{
    public function __construct(
        private readonly ShortDayRepository $days,
        private readonly AdvertisingConsent $consent,
        private readonly Rounds $rounds,
        private readonly Notifier $notifier,
    ) {
    }

    public function __invoke(OutputInterface $output): int
    {
        $counts = $this->rounds->each($this->consent->addressees(...), $this->tell(...));
        if (null !== $counts) {
            $output->writeln(\sprintf('sent: %d, failed: %d', $counts['sent'], $counts['failed']));
        }

        return Command::SUCCESS;
    }

    /**
     * @param list<User> $customers
     *
     * @return list<Notice>|null
     */
    private function tell(array $customers): ?array
    {
        $day = $this->days->findOneBy(['day' => now()->modify('tomorrow')]);

        return null === $day
            ? null
            : $this->notifier->each($customers, HoursEvent::Discount, ['day' => $day], 'hours '.$day->getId(), besides: ContactKind::Phone);
    }
}
```

- `addressees()` returns the numbers of all the customers who can sign in. `each()` puts the notification into the account area of each of them and writes only to those who have agreed to advertising and haven't refused it since
- `Rounds` takes these customers in groups of 50 and calls `tell()` for each group, so the command doesn't run out of memory when there are thousands of them
- Load the short day inside `tell()` and not before the round. After each group `Rounds` clears everything loaded from the database, and a record loaded earlier no longer works
- When `tell()` returns `null`, the round stops. Here it means that tomorrow isn't a short day, or that the administrator has deleted it while the messages were going out
- During quiet hours the round doesn't start, and if they begin in the middle, it stops. That's why the command runs every hour from noon to 8 p.m.: the next run writes to the customers who are left. The others don't get a second message, because `each()` receives the subject, the word `hours` and the number of the day
- `besides: ContactKind::Phone` leaves SMS out, so the company doesn't pay for each message. A customer who has given only a phone number and hasn't connected a bot sees the discount only in the account area. Remove this argument if you want to send SMS too

Turn on "Receive advertising messages" in your profile, add tomorrow to the short days and run `APP_ENV=dev bin/console hours:advertise`. The command answers `sent: 1, failed: 0`. Run it again, and it answers `sent: 0, failed: 0`. The number on your avatar has grown by one: the discount is in the "Notifications" section.

### 4. Test the advertising

A customer refuses advertising in the account area. On a site without it the link for refusing would lead nowhere, so the site sends no advertising at all. The rest of your module doesn't need the account area. Add it for the tests and tell the owner of the site what it's for, in `modules/hours/composer.json`:

```json
"require-dev": {
    "adzercms/cabinet": "^1.0"
},
"suggest": {
    "adzercms/cabinet": "customers agree to news about discounts and refuse them; without it nobody gets them"
},
```

Run `composer update acme/hours` and write `modules/hours/tests/AdvertiseTest.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours\Tests;

use Acme\Hours\Entity\ShortDay;
use AdzerCMS\Core\Account\ConsentKind;
use AdzerCMS\Core\Account\Consents;
use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\Delivery;
use AdzerCMS\Core\Tests\SchemaTestCase;

final class AdvertiseTest extends SchemaTestCase
{
    use Accounts;
    use Configuration;
    use Delivery;

    public function testOnlyTheCustomerWhoAgreedLearnsAboutTheDiscountOnce(): void
    {
        self::mockTime('2026-12-30 12:00');
        $this->configure(self::MAIL);
        $this->record('79991112233', 'anna@company.example');
        $agreed = $this->record('79991112244', 'boris@company.example');
        self::service(Consents::class)->accept($agreed, ConsentKind::Advertising, 'discounts on short days');
        $this->em->persist(new ShortDay(new \DateTimeImmutable('2026-12-31'), '10:00–15:00'));
        $this->em->flush();

        self::command('hours:advertise')->execute([]);
        self::command('hours:advertise')->execute([]);

        self::assertEmailCount(1);
        self::assertEmailAddressContains($this->letter(), 'To', 'boris@company.example');
        self::assertStringContainsString('Unsubscribe from advertising', $this->letterText());
    }
}
```

`record()` creates a customer with a phone number and an email address, and `accept()` does what the mark in the form does. Anna hasn't agreed and gets no email. Boris gets one, even though the command has run twice.

## Deliver notifications through another service

Which interface to implement depends on the service:

- a company that sends SMS: [`SmsGateway`](services.md#send-sms-through-another-company)
- a messenger where a bot writes to people: [`BotGateway`](#connect-the-bot-of-another-messenger)
- anything else, such as an app for push messages or the company chat: `Channel`, described here

Suppose the customers want to get notifications in [ntfy](https://ntfy.sh). It's a free app for a phone, and you can run its server yourself. A person subscribes to an address in the app, and everything sent to this address appears on the phone.

### 1. Create a module

Create the `acme/ntfy` module from the template, as in [the first module](../module-development.md#1-create-a-module-from-the-template), and name it `ntfy notifications`. Such a module doesn't differ from a usual one: `kind()` stays as it is, the name of the module goes to `MODULES`.

### 2. Write the class that delivers the messages

Create `modules/ntfy/src/NtfyChannel.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Ntfy;

use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Contracts\Setting\Owner;
use AdzerCMS\Contracts\Setting\Type;
use AdzerCMS\Core\Notice\Channel;
use AdzerCMS\Core\Notice\Letter;
use AdzerCMS\Core\Notice\Undelivered;
use AdzerCMS\Core\Repository\ConnectedServiceRepository;
use AdzerCMS\Core\Setting\Settings;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

final readonly class NtfyChannel implements Channel, Owner
{
    public const KEY = 'ntfy';
    private const SERVER = 'ntfy.server';

    public function __construct(
        private Settings $settings,
        private HttpClientInterface $http,
        private ConnectedServiceRepository $connected,
    ) {
    }

    public function settingFields(): array
    {
        return [new Field(self::SERVER, t('ntfy.setting.server'), Type::Url)];
    }

    public function server(): string
    {
        return rtrim($this->settings->get(self::SERVER), '/');
    }

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): TranslatableInterface
    {
        return t('ntfy.name');
    }

    public function ready(): bool
    {
        return '' !== $this->server();
    }

    public function missing(): TranslatableInterface
    {
        return t('ntfy.missing');
    }

    public function markup(): bool
    {
        return false;
    }

    public function recipients(array $users): array
    {
        $topics = $this->ready() ? $this->connected->profiles(self::KEY, $users) : [];
        $recipients = [];
        foreach ($users as $at => $user) {
            $topic = $topics[(int) $user->getId()] ?? null;
            if (null !== $topic) {
                $recipients[$at] = $topic;
            }
        }

        return $recipients;
    }

    public function send(string $recipient, Letter $letter, ?int $notice = null): void
    {
        try {
            $status = $this->http->request('POST', $this->server(), [
                'json' => ['topic' => $recipient, 'message' => $letter->text],
                'max_duration' => 15,
            ])->getStatusCode();
        } catch (TransportExceptionInterface $failure) {
            throw new Undelivered($failure->getMessage(), previous: $failure);
        }

        if (200 !== $status) {
            throw new Undelivered(\sprintf('ntfy answered with code %d', $status));
        }
    }
}
```

- `key()` returns the name under which the site remembers that a person has turned these notifications off. Don't change it later
- `label()` is the name on the "Notices" tab of the profile and in the journal
- `ready()` returns `false` while the administrator hasn't filled in the settings. Then the "Notices" tab doesn't offer this way
- `missing()` tells a person who hasn't connected the app what to do. The text is a link to the "Contacts" tab, where you'll put the button
- `markup()` returns `true` if the service shows HTML. Then `Letter` gets the subject, the HTML and the files of the email, and with `false` only the short text from the `.txt.twig` template
- `recipients()` gets a list of people and returns the addresses of those who can be reached, under the same numbers as in the list. The site calls it even when `ready()` returns `false`, so check the settings here too. A mailing passes hundreds of people at a time: read the addresses with one query, as `profiles()` does here
- `send()` sends one message. If the service hasn't accepted it, throw `Undelivered` with the reason: the reason gets to the journal, and the message goes the next way. `$notice` is the number of the message in the journal, if the service needs it

You don't need a table of your own for the addresses: the core keeps connected services in `ConnectedService`, one address of each service per person.

### 3. Let a person connect the app

Put a button into the profile, on the "Contacts" tab, `modules/ntfy/src/NtfyConnection.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Ntfy;

use AdzerCMS\Contracts\Ui\Fragment;
use AdzerCMS\Core\Repository\ConnectedServiceRepository;

final readonly class NtfyConnection implements Fragment
{
    public function __construct(private NtfyChannel $channel, private ConnectedServiceRepository $connected)
    {
    }

    public function place(): string
    {
        return self::CABINET_PROFILE;
    }

    public function fragment(?int $subject): ?array
    {
        if (!$this->channel->ready()) {
            return null;
        }

        $connection = $this->connected->findOneBy(['service' => NtfyChannel::KEY, 'user' => $subject]);

        return ['template' => '@Ntfy/_connection.html.twig', 'context' => [
            'address' => null === $connection ? null : $this->channel->server().'/'.$connection->getProfile(),
        ]];
    }
}
```

The template is `modules/ntfy/templates/_connection.html.twig`:

```twig
<div class="section">
    <div class="section-head">
        <h3>{{ 'ntfy.name'|trans }}</h3>
    </div>
    {% if address %}
        <p>{{ 'ntfy.subscribe'|trans }} <a href="{{ address }}">{{ address }}</a></p>
    {% endif %}
    <form method="post" action="{{ path(address ? 'ntfy_disconnect' : 'ntfy_connect') }}">
        {{ csrf_field() }}{{ back_field() }}
        <button type="submit" class="secondary">{{ (address ? 'core.action.disconnect' : 'core.action.connect')|trans }}</button>
    </form>
</div>
```

The button calls the controller, `modules/ntfy/src/Controller/ConnectionController.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Ntfy\Controller;

use Acme\Ntfy\NtfyChannel;
use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Entity\ConnectedService;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Repository\ConnectedServiceRepository;
use AdzerCMS\Core\Ui\Back;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/ntfy')]
#[IsGranted(Role::USER)]
final class ConnectionController extends AbstractController
{
    public function __construct(
        private readonly ConnectedServiceRepository $connected,
        private readonly EntityManagerInterface $em,
    ) {
    }

    #[Route('/connect', name: 'ntfy_connect', methods: ['POST'])]
    public function connect(#[CurrentUser] User $user, Request $request): Response
    {
        if (!isset($this->connected->of($user)[NtfyChannel::KEY])) {
            $this->em->persist(new ConnectedService($user, NtfyChannel::KEY, bin2hex(random_bytes(16)), null));
            $this->em->flush();
        }

        return $this->redirect(Back::of($request, '/'));
    }

    #[Route('/disconnect', name: 'ntfy_disconnect', methods: ['POST'])]
    public function disconnect(#[CurrentUser] User $user, Request $request): Response
    {
        $connection = $this->connected->of($user)[NtfyChannel::KEY] ?? null;
        if (null !== $connection) {
            $this->em->remove($connection);
            $this->em->flush();
        }

        return $this->redirect(Back::of($request, '/'));
    }
}
```

Anyone who knows an ntfy address can read the messages sent to it. That's why the address is random and not made of the phone number or the ID of the customer. `Back::of()` returns the person to the page where the button was pressed.

### 4. Try it

Add the texts: `ntfy.name` is `ntfy app`, `ntfy.missing` is `connect the ntfy app`, `ntfy.setting.server` is `Address of the ntfy server`, `ntfy.subscribe` is `Subscribe to this address in the ntfy app:`. Run `vendor/bin/adzercms-check`, and it names the packages to add to `require`.

1. In the settings of the site open "ntfy notifications" and enter `https://ntfy.sh` or the address of your own server.
2. Open "Profile", the "Contacts" tab, and press "Connect" under "ntfy app". The address for the subscription appears.
3. Subscribe to it in the app.
4. Delete tomorrow from the short days, add it again and run `hours:remind`. The reminder comes to the phone, and there is no email.

In a test, `HttpAnswers` answers instead of the server, `modules/ntfy/tests/NtfyChannelTest.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Ntfy\Tests;

use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Notice\Notifier;
use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\Browser;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\Delivery;
use AdzerCMS\Core\Tests\HttpAnswers;
use AdzerCMS\Core\Tests\SchemaTestCase;
use Symfony\Component\HttpClient\Response\JsonMockResponse;

final class NtfyChannelTest extends SchemaTestCase
{
    use Accounts;
    use Browser;
    use Configuration;
    use Delivery;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->configure(['ntfy.server' => 'https://ntfy.example'] + self::MAIL);
        $this->customer = $this->record('79991112233', 'anna@company.example');
        $this->client->loginUser($this->customer);
        $this->post('/ntfy/connect');
    }

    public function testNotificationGoesToTheApp(): void
    {
        $answer = new JsonMockResponse(['id' => 'message']);

        $this->notify($answer);

        self::assertSame('https://ntfy.example/', $answer->getRequestUrl());
        self::assertStringContainsString('"message":"Your order is ready"', $answer->getRequestOptions()['body']);
        self::assertEmailCount(0);
    }

    public function testNotificationTheServerRefusedGoesByEmail(): void
    {
        $this->notify(new JsonMockResponse([], ['http_code' => 429]));

        self::assertSame('Your order is ready', $this->letterText());
    }

    private function notify(JsonMockResponse $answer): void
    {
        self::service(HttpAnswers::class)->respond($answer);
        self::service(Notifier::class)->message($this->customer, 'Order', 'Your order is ready');
    }
}
```

## Answer messages sent to the bot

Suppose the company has a bot in MAX. It sends notifications, but people also write to it themselves. Let the bot answer the word "hours" with the opening hours, `modules/hours/src/HoursBot.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours;

use AdzerCMS\Contracts\Notice\BotListener;
use AdzerCMS\Contracts\Notice\Incoming;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

final readonly class HoursBot implements BotListener
{
    private const WORDS = ['hours', 'часы'];

    public function __construct(private HoursSettings $settings)
    {
    }

    public function heard(string $bot, string $service, Incoming $message): ?TranslatableInterface
    {
        return \in_array(mb_strtolower(trim($message->text)), self::WORDS, true)
            ? t('hours.bot.answer', ['lines' => implode("\n", $this->settings->lines())])
            : null;
    }
}
```

Add the `hours.bot.answer` key with the text `We are open:` and `{lines}` on the next line.

The site calls `heard()` for every message to the bot. Return the answer, or `null` if the message isn't for your module: then the site asks the next module. The first answer goes to the person, and nobody else is asked. So don't answer messages you don't understand, otherwise other modules never get them.

- `$bot` is the name of the bot module in lowercase, such as `maxbot`
- `$message->text` is the text, `$message->sender` is the ID of the person in the messenger, `$message->account` is their name there, if it's known
- To find the customer who is writing, call `ConnectedServiceRepository::profile($service, $message->sender)?->getUser()`. It returns `null` if the person hasn't connected the bot in the profile yet. Don't show orders and other personal data to such a person
- The customer gets the answer in the language chosen in the profile, a person without an account gets it in the language of the site

Messages come only from bots that pass them to the site. `max-bot` does: when the administrator saves the token of the bot in the settings, the site asks MAX to send the messages to its address, and the address must have HTTPS. `telegram-bot` only sends notifications, so your module gets nothing from it.

You can check the answers without a messenger, `modules/hours/tests/HoursBotTest.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours\Tests;

use Acme\Hours\HoursBot;
use AdzerCMS\Contracts\Notice\Incoming;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\SchemaTestCase;

final class HoursBotTest extends SchemaTestCase
{
    use Configuration;

    public function testBotTellsHoursAndLeavesOtherMessagesToOtherModules(): void
    {
        $this->configure(['hours.lines' => 'Mon–Fri 10:00–20:00']);
        $bot = self::service(HoursBot::class);

        $answer = $bot->heard('maxbot', 'maxbot', new Incoming(' Hours ', '42', null));

        self::assertSame("We are open:\nMon–Fri 10:00–20:00", self::phrase($answer ?? self::fail('the bot is silent')));
        self::assertNull($bot->heard('maxbot', 'maxbot', new Incoming('Hello', '42', null)));
    }
}
```

## Connect the bot of another messenger

If the site has no module for your messenger, write one the way [the SMS module](services.md#send-sms-through-another-company) is written, with these differences: `kind()` returns `CoreKind::Bot`, `provide` names `adzercms/bot-implementation`, and the name of the module goes to `BOT_MODULES`. The name of the messenger is the text of the key made of the module name and `name`, such as `maxbot.name`.

The class implements `AdzerCMS\Contracts\Notice\BotGateway`:

- `credentials()` lists the fields for the keys of the bot. The constant `TOKEN` is the name of the field for the token
- `service()` returns the name under which the site remembers who has connected the messenger. If the site also has [a sign-in module](sign-in.md#add-a-sign-in-button) for this messenger, return the name of that module in lowercase: everyone who has signed in through the messenger then gets notifications without connecting the bot
- `send()` sends a text to a person by their ID in the messenger. If the messenger refuses, throw `BotFailed` with the reason

That is enough if people sign in through the messenger: this is how [`telegram-bot`](../../packages/telegram-bot/src) works. Without such a sign-in the site has to learn who is writing. For this, implement `AdzerCMS\Contracts\Notice\BotEvents` instead of `BotGateway`, as [`max-bot`](../../packages/max-bot/src) does. A customer presses "Connect" in the profile, the messenger opens the bot, the bot gets a code, and the site finds the customer by it. The interface adds these methods:

- `startLink()` returns the link that opens the bot and passes it the code. If there is no such link, throw `BotFailed`: the site shows the code, and the customer sends it to the bot by hand
- `origin()` returns the address of the site the link leads to, such as `https://max.ru`. Without it the browser doesn't let the button open the link
- `subscribe()` asks the messenger to send messages to the address `$url` together with `$secret`. The site calls it when the administrator saves the settings and then every 15 minutes, so first check whether the messenger already does it
- `authentic()` checks that the request has come from the messenger, that is, carries the same `$secret`. The site answers other requests with code 403
- `incoming()` takes the text and the sender out of the request and returns `Incoming`, or `null` if it isn't a message

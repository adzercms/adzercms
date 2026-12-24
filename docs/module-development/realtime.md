# Update open pages without reloading

English | [Русский](realtime.ru.md)

This guide is for module developers. The administrator will open the list of reviews, and a new review will appear in it a second after a customer sends it. The customer will see the decision about the review just as fast. Nobody has to reload the page, and you don't have to write JavaScript.

The example continues the reviews from [Check what customers send before it's published](moderation.md).

When a review changes, the site sends a signal to the real-time server, a separate program that keeps a connection with every open page. The server passes the signal to the browsers, and each browser requests its page again and replaces the parts you have marked. The signal carries no data, so a customer sees only what their own page shows.

Only people who have signed in get the signals. A visitor who hasn't signed in sees the change after reloading the page.

## 1. Start the real-time server

AdzerCMS works with Centrifugo, a free program. [Install it](https://centrifugal.dev/docs/getting-started/installation) on your computer and create the file `centrifugo.json` outside the directory of the site:

```json
{
  "client": {
    "token": {"hmac_secret_key": "local-token-key-of-at-least-32-characters"},
    "allowed_origins": ["http://127.0.0.1:8080"]
  },
  "http_api": {"key": "local-api-key"},
  "channel": {
    "namespaces": [
      {
        "name": "personal",
        "allow_user_limited_channels": true,
        "allow_subscribe_for_client": true,
        "history_size": 20,
        "history_ttl": "300s",
        "force_recovery": true
      },
      {
        "name": "staff",
        "history_size": 20,
        "history_ttl": "300s",
        "force_recovery": true
      }
    ]
  }
}
```

- `hmac_secret_key` and `key` are the keys the site will use. The first one must have at least 32 characters
- `allowed_origins` is the address you open the site at. Centrifugo refuses pages from other addresses, and `http://localhost:8080` is another address
- `personal` holds the signals for customers, `staff` holds the signals for administrators. The site uses these two names, so don't change them
- With `history_size`, `history_ttl` and `force_recovery` a browser that has lost the connection finds out after reconnecting that it has missed signals, and updates the page

Start the server and leave it running:

```sh
centrifugo -c centrifugo.json
```

On a site that has visitors, the browser connects to Centrifugo [through the web server](../../packages/realtime/docs/guide.md#set-up-the-web-server).

## 2. Connect the server to the site

Install the two modules on the site:

```sh
composer require adzercms/realtime adzercms/centrifugo
```

In the `.env` file add `Realtime` to `MODULES` and choose the server:

```dotenv
MODULES=Hours,Realtime
HUB_MODULE=Centrifugo
```

Write the addresses and the keys from `centrifugo.json` into `.env.local`:

```dotenv
REALTIME_URL=http://127.0.0.1:8000
REALTIME_WS_PATH=ws://127.0.0.1:8000/connection/websocket
REALTIME_TOKEN_SECRET=local-token-key-of-at-least-32-characters
REALTIME_API_KEY=local-api-key
```

In `modules/hours/composer.json`, add a line to `require` and run `composer update acme/hours`:

```json
"adzercms/realtime": "^1.0",
```

## 3. Mark the parts to update

In `modules/hours/templates/admin/reviews.html.twig`, tell the list to update:

```twig
{% embed '@Theme/_table.html.twig' with {live: true} %}
```

In `modules/hours/templates/cabinet/review.html.twig`, replace the line with the state of the review:

```twig
<p id="hours-review" data-live>{% if review %}{{ badge(review.decision) }} {{ review.reason }}{% endif %}</p>
```

`data-live` marks a block to update. The browser finds the same block in the new page by its `id`, so no other element of the page may have this `id`.

The paragraph is on the page even when the customer has no review yet. The browser replaces a block only if the block is on both pages, the open one and the new one. If the condition were around the whole paragraph, a page opened before the first review would never show the state. When an empty block leaves a frame or a gap on the page, hide it with the `hidden` attribute instead of removing it.

The number next to "Reviews" in the menu is already marked, the theme does it.

## 4. Name the changes that matter

Create `modules/hours/src/LiveReviews.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours;

use Acme\Hours\Entity\Review;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Realtime\LiveEntities;

final readonly class LiveReviews implements LiveEntities
{
    public function fields(): array
    {
        return [Review::class => ['text', 'decision']];
    }

    public function owner(object $entity): ?User
    {
        return $entity instanceof Review ? $entity->getAuthor() : null;
    }

    public function staff(): bool
    {
        return true;
    }
}
```

- `fields()` returns the entity and its fields that the pages show. The site sends a signal when one of these fields changes, and also when a review is created or deleted. An empty list instead of the fields means any field. Leave out the fields the pages don't show: after each signal the browsers request their pages again
- `owner()` receives the changed review and returns the customer whose pages have to be updated. Return `null` if no customer sees the record
- `staff()` tells whether to update the pages of the administrators too

You don't have to call this class: the site finds it by the interface and sends the signal itself after the review is saved.

`fields()` can return several entities. Then `owner()` receives a changed record of any of them, so check its class first.

## 5. Try it

1. Open "Reviews" in the admin panel. In a private window sign in as a customer and open "Review" in the account area. Put the windows side by side: a page in a hidden tab is updated only when you return to it.
2. Send a review as the customer. It appears in the list of the administrator, and the number next to "Reviews" in the menu grows by one.
3. Press "Open" in the row of the review, then "Publish". The page of the customer shows "Published" instead of "Waits for a decision".

If the pages don't change:

- The page of a signed-in user fails with `Provided key is too short`. Make `REALTIME_TOKEN_SECRET` and `hmac_secret_key` at least 32 characters long
- The console of the browser shows that the WebSocket connection failed with the code 403, and Centrifugo prints `request Origin is not authorized`. Add the address of the site to `allowed_origins`
- Centrifugo prints `invalid connection token`. `REALTIME_TOKEN_SECRET` differs from `hmac_secret_key`
- The browser doesn't even try to connect. One of the four `REALTIME_…` variables is empty, or the page has no blocks with `data-live`
- The browser is connected, but the page stays the same. Look for `Page updates not delivered` in `var/log/dev.log`, the reason follows. `HTTP/1.1 401` means that `REALTIME_API_KEY` differs from `key`. If there is no `api/broadcast` request in the log after the change, the changed field isn't in `fields()`

The test doesn't need the server: `realtime` comes with a replacement for tests, `HeraldHub`, which remembers the signals. Tell the site where to find it: add a line to `autoload-dev` in `composer.json` of the site and run `composer dump-autoload`:

```json
"AdzerCMS\\Realtime\\Tests\\": "vendor/adzercms/realtime/tests/"
```

Create `modules/hours/tests/LiveReviewsTest.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours\Tests;

use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\Browser;
use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\Realtime\Tests\Fixture\HeraldHub;

final class LiveReviewsTest extends SchemaTestCase
{
    use Accounts;
    use Browser;

    public function testNewReviewRefreshesThePagesOfItsAuthorAndOfTheAdministrators(): void
    {
        $customer = $this->record('79991112233', 'anna@company.example');
        $this->client->loginUser($customer);
        $this->post('/cabinet/hours/review', ['text' => 'Friendly staff']);

        self::assertSame([['herald:'.$customer->getId().'@localhost', 'staff:localhost']], self::service(HeraldHub::class)->released());
    }
}
```

`released()` returns the signals sent since the previous call. Each signal is a list of its recipients: here it's the customer, by the number of the user, and `staff`, all the administrators. `localhost` is the domain of the site.

## Choose what to put into a block

- A form. While a person is typing in a block or has changed a field in it, the browser doesn't touch this block, otherwise the typed text would disappear. The new data waits until the person leaves the field and the field has its former value again. So keep the form outside the block, as on the page with the review: the state changes even while the customer is rewriting the text
- The error message of a form. The browser requests a new page, and there is no message on it, so the message disappears with the first signal. Show it outside the block
- Elements your script works with. After an update these are new elements, and the handlers you added to the old ones don't work any more. Add the handler to `document`, or add it again on the `htmx:load` event: it comes after each update, and `event.target` is the new block. Tables, photos and the text editor of the theme do this themselves

The window with a review isn't updated while it's open. If the customer rewrites the review at this moment, [`Moderation::decide()`](moderation.md#3-give-the-administrator-the-decision) notices it and doesn't publish the text the administrator hasn't read.

## Change many records at once

Suppose a command imports a thousand reviews and calls `flush()` after each of them. The site sends a thousand signals, and the command waits for the server every time. Do the import in one transaction, with `wrapInTransaction()` of the entity manager, and the site sends one signal when the command ends.

The site notices only the changes that Doctrine makes when it saves entities. After an `UPDATE` query in SQL or DQL there is no signal, and the open pages stay the same. If people have to see the change at once, load the entities, change them and call `flush()`.

## If the module can work without live pages

The reviews are useful without a real-time server too. If you don't want every site with your module to enable `Realtime`, move `adzercms/realtime` from `require` to `require-dev` for the tests and add it to `suggest`:

```json
"require-dev": {
    "adzercms/realtime": "^1.0"
},
"suggest": {
    "adzercms/realtime": "new reviews and decisions appear on open pages"
},
```

On a site without this package there is no `LiveEntities` interface, and the site can't load `LiveReviews`. Make a service of this class only when the interface exists. In `modules/hours/src/HoursBundle.php`:

```php
use AdzerCMS\Realtime\LiveEntities;
```

```php
$container->services()->defaults()->autowire()->autoconfigure()
    ->load(__NAMESPACE__.'\\', '../src/')
    ->exclude(['../src/Entity/', '../src/HoursBundle.php', '../src/LiveReviews.php']);

if (interface_exists(LiveEntities::class)) {
    $container->services()->set(LiveReviews::class)->autowire()->autoconfigure();
}
```

The templates stay as they are: without `Realtime` the browser ignores `data-live`.

## Connect another real-time server

Suppose your company already has a real-time server, and you don't want to run Centrifugo next to it. The server will do if it delivers a message to a chosen channel and lets a browser in by a token that the site has signed. Pusher and the servers compatible with it won't do: they want a signature for the number of each connection, and the site doesn't know this number.

Create a module for the server like [the module for SMS](services.md#1-create-a-module). Its `kind()` returns `HubKind::Hub`, `provide` contains `adzercms/hub-implementation`, `require` contains `adzercms/realtime`. Write the name of the module in `HUB_MODULE` instead of `Centrifugo`. The module has a class and a script, take both from the `centrifugo` module as an example: [`packages/centrifugo/src/CentrifugoHub.php`](../../packages/centrifugo/src/CentrifugoHub.php) and [`packages/centrifugo/public/client.js`](../../packages/centrifugo/public/client.js).

The class implements [`RealtimeHub`](../../packages/realtime/src/RealtimeHub.php):

- `ready()` returns `false` until the keys of the server are set. Meanwhile the site works without signals
- `endpoint()` returns the address the browser connects to. The site itself allows the pages to connect to this address
- `personal()` receives the number of the user together with the domain of the site, such as `5@example.com`, and returns the name of the channel of this user. The domain is there so that several sites can share one server
- `publish()` receives a list of channels and sends the message to each of them. The user waits for the page during this call, so set a short timeout. Don't throw exceptions: the change has already been saved, and the user would get an error page
- `connectionToken()` returns the token that lets the browser connect and listen to the channel of the user
- `subscriptionToken()` returns the token for one more channel. The site calls it only for administrators, their channel is `staff:example.com`
- `client()` returns the path of the script in `public/`, such as `bundles/centrifugo/client.js`

The script exports the function `connect({endpoint, token, channels, renew}, event)`, the site calls it on every page that has blocks with `data-live`:

- `endpoint` and `token` are what `endpoint()` and `connectionToken()` returned
- `channels` is a list of objects with the name of the channel in `channel`. The channel of the administrators also has its own `token`
- `renew()` requests a new token when the old one expires: `renew('')` for the connection, `renew(channel)` for the channel of the administrators. It returns a promise. `null` in it means that the user has signed out or is no longer an administrator, so stop connecting
- `event()` updates the page. Call it after each message, and also after a break in the connection if messages could be lost during it

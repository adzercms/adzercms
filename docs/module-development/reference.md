# Module reference

English | [Русский](reference.ru.md)

This page lists what a module can do and which interface it takes. If you're writing your first module, start with [Writing a module](../module-development.md).

## Package

Start a module in the `modules/` directory of an instance:

```sh
composer create-project adzercms/module-skeleton modules/pigeon --stability=dev --no-install
composer require acme/pigeon:@dev
```

`create-project` asks for the package name, the namespace, the bundle class and what the module does, in English and in Russian. The new package is a feature module with its bundle, a test and CI that runs the [module check](#module-check). The bundle registers the classes of `src/`, except for `src/Entity/`, as services, so a new class works without a line of configuration. [Enable it](../modules.md#enable-a-module) to see it on the site. Here is the `composer.json` of a module that sends SMS:

```json
{
    "name": "acme/pigeon",
    "type": "adzercms-module",
    "description": "SMS through a pigeon post",
    "license": "MIT",
    "require": {
        "adzercms/contracts": "^1.0",
        "symfony/dependency-injection": "7.4.*",
        "symfony/translation": "7.4.*"
    },
    "provide": {
        "adzercms/sms-implementation": "1.0.0"
    },
    "autoload": {
        "psr-4": {"Acme\\Pigeon\\": "src/"}
    },
    "extra": {
        "adzercms": {
            "bundle": "Acme\\Pigeon\\PigeonBundle",
            "description": {"ru": "SMS голубиной почтой"},
            "title": {"en": "Pigeon SMS", "ru": "SMS голубями"}
        }
    }
}
```

`extra.adzercms.bundle` points to the bundle class. The class name without `Bundle` is the module key, and it must be unique among installed modules. If your module requires another module's package, that module has to be enabled too. When a new version of your module adds such a requirement, an update from the admin panel enables the required module on the site itself.

`description` says in English what the module does, and `extra.adzercms.description` translates it into the other engine languages. The Extensions section of the admin panel shows it in the reader's language, for packages that aren't installed yet too. `vendor/bin/adzercms-check` rejects a module without the description or without one of its translations.

`extra.adzercms.title` names the module in every engine language, English included. The module page and its settings page in the admin show the title in the reader's language. `vendor/bin/adzercms-check` rejects a module without the title in one of the engine languages.

`extra.adzercms.categories` lists one to three categories of what the module is for, the values of [`AdzerCMS\Contracts\Module\Category`](../../packages/contracts/src/Module/Category.php). The Extensions section of the admin panel and the [extension catalog](../../packages/extensions/docs/publishing.md) filter by them. A module without a known category goes under Other, and categories past the third are ignored.

You don't require a module of some kind by its package name but through the kind's virtual package `adzercms/<kind key>-implementation`. Every module of a kind lists it in `provide` with the engine version whose contracts it implements; a kind module without that entry stops the build. This way Composer installs the requiring module only together with some module of the kind, and the instance builds only when such a module is enabled. A module with pages needs a theme: `"adzercms/theme-implementation": "^1.0"`. Modules needed only by the tests, such as the admin, go to `require-dev`: the module's test suite enables them itself.

A package requires every package and every PHP extension whose classes, functions or constants its code uses. A dependency that arrives through another package breaks as soon as that package drops it. `vendor/bin/adzercms-check` uses [composer-dependency-analyser](https://github.com/shipmonk-rnd/composer-dependency-analyser) to find missing, unused and misplaced requirements in the package's PHP files outside `tests/`, and rejects them. If a dependency is used only by the bundle configuration or by templates, exclude it from the unused ones in `composer-dependency-analyser.php` at the package root, the analyser's configuration. A package your module uses only when it happens to be installed goes to `suggest`.

## Links to the admin and the cabinet

Links to admin and cabinet pages are built through entries: the Twig functions `admin('user', {id: id})` and `cabinet('profile')`, and in code `AdzerCMS\Core\Ui\Entries::url()` with `AdminEntry` or `CabinetEntry`. Without a module of that kind the entry returns `null`, and the page simply leaves the link out. A list inside a tab of the admin dashboard or the user card pages by the route of its entry, `AdminEntry::Dashboard->route()` or `AdminEntry::User->route()`. The settings page of a module is `AdminEntry::ModuleSettings` with the module key in `key`: a section that has nothing to show without credentials leads there. `vendor/bin/adzercms-check` rejects a string in `src/` or in a template that names a route of an installed admin, cabinet, theme or other kind module outside that module.

## Admin and cabinet pages

A feature module describes its parts of the admin, the cabinet and the site menu with services implementing the `AdzerCMS\Contracts\Ui` interfaces, and the enabled admin or cabinet module renders them in its frame. Such services are registered by autoconfiguration.

- `Menu` — `items()` returns the menu items for an `Area`, the admin or the cabinet. A `MenuItem` holds a route, a label, a weight, related routes (the item stays active on them), a group, a counter, a dialog flag and, for the cabinet's bottom bar, an icon from the theme's set with a short label. Items with an equal group label share the group; the cabinet's record group, which the profile and logout items belong to, is labelled by the core key `core.menu.record`.
- `SiteSections` — `sections()` returns the module's public sections for the site menu as `MenuItem` items with a route, a label, a weight and related routes. The optional `parameters` of the route and the `fragment`, an anchor of its page, make several sections of one route: the section with the parameters of the open page is current, a section with an anchor never is. `SiteMenu` gets the sections by the keys `route?name=value#anchor`, only the route for a section without both.
- `Tabs` — tabs of a page by its key: `Tabs::ADMIN_DASHBOARD`, `Tabs::ADMIN_USER` or `Tabs::CABINET_HOME`. `tabs()` returns `Tab` items with a key, a label, a weight and an optional count, and `tab()` builds the template and context of the active tab only.
- `Fragment` — a fragment of someone else's page at a given place: `Fragment::HEAD`, `TOP` (the header and navigation of the `top` layout instead of the panel ones), `HEADER`, `CABINET_HOME`, `CABINET_PROFILE` (the profile under the contacts), `ADMIN_DASHBOARD`, `ADMIN_DASHBOARD_ACTIONS`, `ADMIN_USER`, `ADMIN_SETTINGS_MODULE` followed by the module key (blocks of the module's settings page under its fields; a block gives the page to a module without fields), `END` (the end of the page body, for the module's windows over any page). `null` leaves the place empty.
- `Columns` — the module's columns in someone else's list, `Columns::ADMIN_USERS`. `cells()` returns the `Cell` values for every row of the page in one call: text with its sign, bold, a note in brackets, a warning mark with its text on hover and further parts; and `search()` returns the rows the module finds by its own fields. A `Column` sorts the list by its `order`: a DQL subquery of the column's value from the expression of the row id it receives.
- `ContentSource` — extra sources for the `form-action`, `script-src`, `connect-src`, `frame-src` and `style-src` directives of the Content Security Policy.

A status label is `Badge::good()`, `warn()`, `bad()` or `idle()`. When an action can't go ahead, it refuses with `AdzerCMS\Contracts\Refusal`, giving the reason and the route where it can be fixed.

A list polled from an outside service sorts and searches a snapshot, `AdzerCMS\Core\Module\Snapshot`. The theme's button `@Theme/_rescan.html.twig` with the arguments `route`, `params` and `target`, the id of the block to refresh with the list by default, polls the service past the snapshot: its request carries the `Snapshot::RESCAN` header.

## Colors of the theme

The styles of a module take colors from the CSS variables every theme declares on `:root`, the cases of `AdzerCMS\Contracts\Ui\ThemeRole`:

- `--bg` — the background of a page and of a field, `--surface` — of a card and of a window
- `--text` — the text, `--text-muted` — a hint and a label, `--border` — a border
- `--primary` — an accent fill and border, `--on-primary` — the text on that fill, `--primary-text` — a link and accented text on the background
- `--error`, `--success`, `--warning` — the colors of a status

A role holds the values of the light and the dark scheme at once, so a module needs no styles of its own for the dark one. Mix any other shade from the roles: `color-mix(in oklab, var(--success) 12%, var(--surface))` is a soft background of a status, `color-mix(in oklab, var(--success) 60%, var(--text))` is the text on it. The other variables of the engine theme may be missing in another theme: give them a fallback, `var(--radius, 10px)`.

## Bundle

The bundle extends `AdzerCMS\Contracts\Module\Module`: `kind()` names the module's kind, and `kinds()` lists the kinds the module declares itself (none by default). Symfony Flex doesn't add such a bundle to `config/bundles.php`: the instance picks its modules in its environment.

```php
namespace Acme\Pigeon;

use AdzerCMS\Contracts\Module\CoreKind;
use AdzerCMS\Contracts\Module\Kind;
use AdzerCMS\Contracts\Module\Module;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

final class PigeonBundle extends Module
{
    public static function kind(): Kind
    {
        return CoreKind::Sms;
    }

    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $container->services()->set(PigeonGateway::class)->autowire()->autoconfigure();
    }
}
```

A feature module returns `CoreKind::Feature`. If it has replaceable parts of its own, those are its kinds: an enum implementing `AdzerCMS\Contracts\Module\Kind`. Each kind has a key, an environment variable key and a one-module-or-list flag.

## Kind module with a list

SMS gateways, captchas, login services and bots implement the contract of their kind. That contract extends `AdzerCMS\Contracts\Module\Switchable`: the module declares its credential fields, the core keeps them in the settings `<kind>.<module>.<field>` next to the `enabled` switch and passes the values into every call.

```php
namespace Acme\Pigeon;

use AdzerCMS\Contracts\Module\Credentials;
use AdzerCMS\Contracts\Notice\SmsFailed;
use AdzerCMS\Contracts\Notice\SmsGateway;
use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Contracts\Setting\Type;

use function Symfony\Component\Translation\t;

final class PigeonGateway implements SmsGateway
{
    public function credentials(): array
    {
        return [new Field('token', t('pigeon.token'), Type::Secret, required: true)];
    }

    public function send(Credentials $credentials, string $phone, string $text): void
    {
        // call the provider with $credentials->get('token'), throw SmsFailed when it refuses
    }

    public function contract(Credentials $credentials): array
    {
        return [];
    }
}
```

The service must live in its bundle's namespace: that's how the core knows which module it belongs to.

The service with the credential fields also implements `AdzerCMS\Contracts\Setting\Guided`: `guide()` returns the steps to get the credentials at the external service as phrases of the module's catalog, one action per step: where to go, what to press, what to copy into which field, with the field's label and the full address. The settings page of the module in the admin lists them above its fields.

## Traffic

An analytics counter module shows the site traffic in the admin with a service implementing `AdzerCMS\Contracts\Analytics\Traffic`; it's registered by autoconfiguration. `available()` tells whether the counter can give reports now, such as when it has its number and token. `report()` gets the first and the last day of the period and a `Step` of a day, a week or a month, and returns a `Report` or a `Refusal` with the reason from the service: the visitors, visits and views of the whole period, where a person who came on different days counts once, the same numbers by steps, and the first day of the counter statistics. The "Traffic" tab of the admin dashboard takes the first available report, and without one there is no such tab.

## User creation

A feature module can offer the admin other places to create a user in, such as the sites the instance serves, with a service implementing `AdzerCMS\Contracts\Account\UserPlaces`; it's registered by autoconfiguration, and one module of the instance provides places. `label()` names the place field of the new user form, `places()` returns the place titles by key, and `create()` gets the picked key and a `Newcomer` with the name, the normalized phone and email and the password the admin typed, and returns a `Refusal` or `null` once the user exists there. The instance checks only the form of the contacts and the password length, the place checks the rest. The comment, notes, state and role belong to a user of the instance, and a user created at a place doesn't appear in its list.

A module that creates or changes a user checks the contacts with `AdzerCMS\Core\Account\Contacts`: the static `forms()` takes the raw phone and email by `ContactKind` value and returns them normalized or a `Refusal` for a malformed one, and `free()` also refuses a contact that another user holds and names that user.

A feature module closes creating users on the instance itself with a service implementing `AdzerCMS\Contracts\Account\UserCreation` whose `here()` returns `false`: the form then creates users only at the module places, and without places the admin has no button to add a user and the form answers 404.

The admin picks the role of a user only when a feature module has a section in the cabinet: its `Menu` service returns items for `Area::Cabinet`. Without such a section the user form has no role field: a user the admin creates is an administrator, and a saved user keeps the role.

## Module management

A feature module closes managing modules in the admin with a service implementing `AdzerCMS\Contracts\Module\ModuleManagement`; it's registered by autoconfiguration. `allowed()` is asked on each request, such as by how the admin signed in: when it returns `false`, the admin has no Extensions section and no Extensions settings page with the catalog address and the module sources, and their addresses send the admin home. Console commands and the instance job apply module operations as before.

## Notification channel

A feature module can add a notification channel of its own with a service implementing `AdzerCMS\Core\Notice\Channel`; it's registered by autoconfiguration. The channel goes right after the bots and before the phone and email: in the delivery order of every notification, in the cabinet's switches and in the log. When the channel has nowhere to deliver a notification to a user, `missing()` tells them what to do to make it work. The way to connect the channel is rendered as a `Fragment` at `Fragment::CABINET_PROFILE`, which is also where `missing()` leads.

## Bot messages

A feature module receives what people write to the bots through a service implementing `AdzerCMS\Contracts\Notice\BotListener`; it's registered by autoconfiguration. `heard()` gets the bot's module key, its login service and the `Incoming` message, and returns a reply to the sender or `null` if the message isn't for this module. Listeners are asked in turn, with the core's connection codes first; the first reply goes to the sender and ends the round. `AdzerCMS\Core\Notice\BotLink::code()` issues a code from the core's alphabet, and `hash()` gives the hash of a typed code for storage.

## Login listeners

A feature module waiting for a sign-in through a service can take the login service's profile instead of signing the user in to the site. That's what a service implementing `AdzerCMS\Contracts\Login\LoginListener` is for; it's registered by autoconfiguration. `entered()` gets the login service's key, its `Profile` and the return request, and returns a response or `null` if the sign-in isn't for this module. The first response completes the return: nobody signs in and nothing gets connected.

## Login service

A login service implements `AdzerCMS\Contracts\Login\LoginService`. `authorization()` returns the authorization endpoint with the client id and scope, `pkce: false` for a service without PKCE, `nonce: true` for a service that checks `nonce` in its `id_token`, and any extra query parameters. The core adds `state`, the redirect URI and a one-time secret: `code_challenge` for PKCE, or the `nonce` value as is.

`profile()` receives the return as a `Callback`: the code, `state`, the secret as `code_verifier` or the expected `nonce`, the redirect URI and any query parameter through `parameter()`. The service is called through `Exchange`: if the response isn't 200, contains `error` or doesn't arrive at all, `LoginFailed` is thrown with the reason. The response comes as an `Answer`: `text('user', 'email')` reads a field by a chain of keys, and a missing, empty or non-scalar field gives `null`. `claims()` takes an `id_token` together with the JWKS address, the issuer and the client id, checks the signature with the service's keys, `iss`, `aud` and expiry, and returns the claims as an `Answer`. `Client::basic()` builds the `Authorization` header from the application ID and secret. The module throws its own refusals as `LoginFailed` and in the end returns a `Profile` with the profile id at the service. Set `phoneVerified` or `emailVerified` only when the service vouches for that contact: by its `phone_number_verified` or `email_verified` claim, or when the service binds that contact to the account only after confirming it, like a phone bound by a code. The core finds a record, fills empty contacts and opens a new record only by vouched contacts; an unvouched contact of another record turns the sign-in away. The application ID and secret fields are `AdzerCMS\Contracts\Login\Client::Id->field()` and `Client::Secret->field()` with the core's labels. The service icon is its official logo in the package's `public/icon.svg`.

In the application settings on the service side, register the redirect URI `https://<host>/login/<module key in lower case>/callback`. Sign-in starts at `/login/<module key in lower case>`. A step of the guide gives this address in full: the service takes `AdzerCMS\Contracts\Login\Redirects` in its constructor, and `uri($this)` returns the redirect URI of the site.

## Messenger mini app

A feature module that opens the account inside a messenger implements `AdzerCMS\Contracts\Login\MiniApp`: `service()` returns the key of the messenger's service, the same one its login service and bot use, and `name()` its label. The connected profile counts as a way to sign in, and the profile page lists it. The module checks the launch data itself, marks the session with `AdzerCMS\Core\Session\Embedded::open()` and passes the `Profile` to `AdzerCMS\Core\Login\ConnectedServices`: `enter()` signs in or creates a record, `link()` connects the profile to a record.

In a marked session the Twig function `embedded()` returns `true`, the record menu has no sign-out, and the header and the profile offer no choice of the theme. The scheme of the pages comes from the `theme` cookie, `light` or `dark`, past the choice of the record: the client of the module writes it and sets the colors of the messenger as the variables of `AdzerCMS\Contracts\Ui\ThemeRole` in the style of the root element. If the messenger opened the site in a frame, the session cookie goes out with `SameSite=None` and `Partitioned`; the module allows the frame through `frame-ancestors` of its `ContentSource`.

One bot can open the accounts of several sites: the site of the bot checks the launch data and passes the profile on. On that site a service implements `AdzerCMS\Contracts\Login\ProfileSender`: `site()` returns the origin of the site named by the start parameter of the launch, `https://<host>`, or `null`, and `token()` signs the profile for the address of the mini app on that site. On the other site a service implements `ProfileReceiver`: `profile()` returns the profile of a token issued for the given address, once and before it expires, and `link()` the launch link for the owner of the site, or `null` while the service isn't set up. With a link the bot ID of `telegram-app` is optional. Telegram answers the pages of another domain only after the domain protection of the mini app is switched off in @BotFather.

## Package layout

- `src/Entity/` — Doctrine entities with attributes; table names start with the module name
- `migrations/` — migrations in the `<bundle namespace>\Migrations` namespace
- `src/Controller/` — controllers with route attributes
- `templates/` — Twig templates under `@<Module>`
- `translations/` — XLIFF catalogs `messages+intl-icu.<lang>.xlf`; keys start with the module name, the English catalog is required, every language has the same set of keys, and every key of the code and templates is in the English catalog of the module or of a module it requires
- `tests/` — PHPUnit tests

The core wires up the entities, migrations and routes of an enabled module by itself.

To let a site owner edit only plain public copy, register a service for `AdzerCMS\Admin\TranslationScope`. For each domain and message key, return a translated location label and optionally a route with its parameters in `route` and `parameters`. Return `null` to exclude the key. The admin applies the selection to the list and editor, including direct requests. Messages with ICU arguments are excluded. Without a scope, the editor uses the full catalog and recorded locations.

Show dates in the reader's language through the translator, not with Twig's `date` filter. Inside a phrase, a date is an ICU argument with a skeleton, such as `{until, date, ::yMMdd}`. A date on its own takes a core key: `core.moment.day`, `core.moment.time`, `core.moment.day_time` or `core.moment.month` with the `at` argument. An instance changes how dates look by overriding these keys in its own catalog.

Sums go out with the ruble sign in the reader's language: the `money` filter gives whole rubles, `precise` adds kopecks when there are any. In code, `AdzerCMS\Core\Ui\Money::rubles()` and `precise()` give a translatable sum for a phrase argument. Don't append the sign yourself; a field or column label names the unit in its own phrase.

Buttons of a general action take core keys: `core.action.close`, `core.action.save`, `core.action.edit`, `core.action.drop` and `core.action.to_list` on the page of a record. An action on a particular object and a field label take keys of your module. A modal window starts with the theme's header `@Theme/_modal_header.html.twig` with the `title` argument; it holds the close button. A file field is the theme's `@Theme/_file.html.twig` with the `name` and `accept` arguments, optional `id`, `multiple` and `required`: the button speaks the language of the page and the picked file names follow it. The picked file goes to the server at once, with progress in the field, and reaches your controller in `$request->files` under the field name as before; a dialog form sent before the upload ends closes at once and goes when the upload ends. To change the file before the upload, listen to the `file:prepare` event of the field and set `event.detail.task` to a function that takes the picked files and an `AbortSignal` and returns a promise of the files to send: the form waits for it, and the message of its error is shown at the field.

## Tests

A module's tests run in an instance that keeps the module in `modules/`. Composer reads `autoload-dev` and `require-dev` of the root package only, so the instance maps the module's test namespace and requires the modules of its `require-dev` itself, and adds a suite named after the module key to `phpunit.dist.xml`. A module installed only by `require-dev` is visible to the test environment only.

```json
"autoload-dev": {
    "psr-4": {"Acme\\Pigeon\\Tests\\": "modules/pigeon/tests/"}
}
```

```xml
<testsuites>
    <testsuite name="Pigeon">
        <directory>modules/pigeon/tests</directory>
    </testsuite>
</testsuites>
```

A suite enables its own module, the modules it requires, the modules from its `require-dev` and one module of every kind it needs. If the module has entities, add the core's migrations test to its suite: `<file>vendor/adzercms/core/tests/Schema/MigrationsTest.php</file>`. Point `.env.test.local` to an empty test database: all suites share it, and the first test of a run drops it and runs the migrations again.

```sh
composer dump-autoload
bin/phpunit --testsuite Pigeon
vendor/bin/adzercms-check
```

A database test extends `AdzerCMS\Core\Tests\SchemaTestCase`, and responses of external services are set up with `AdzerCMS\Core\Tests\HttpAnswers`. Services the module's tests give to the tests of other modules go to `tests/services.php` of its package: in the test environment the core imports it for a selected module whose test namespace is autoloaded.

## Module check

The module check runs in an instance with the module installed. It enables the module the way its test suite does and stops at the first failed check:

```sh
bin/php vendor/bin/adzercms-module-check acme/pigeon
```

- `build` — the container builds with the module, and its services get arguments of their declared types
- `catalogs` — the module's translation catalogs pass the `translations/` rules above
- `routes` — the module takes routes of kind modules only through [entries](#links-to-the-admin-and-the-cabinet)
- `audit` — `composer audit` finds no advisory for the packages the module alone adds to the instance
- `phpstan` — PHPStan of the module's `src/` at the engine's level
- `psalm` — Psalm taint analysis of the module's `src/` with the Symfony plugin: request data doesn't reach the sinks Psalm tracks, such as SQL, shell commands and file paths. The Symfony plugin takes the body of any `Response` for HTML, so a plain text response is `AdzerCMS\Core\Http\TextResponse`. The host of a machine an operator enters goes through `AdzerCMS\Core\Account\Hostname::host()`: a fully qualified name or an IP address, otherwise `null`
- `boundary` — the module doesn't override or decorate services of other packages and keeps their routes, console commands and translations; its migrations create and change only the tables of its own entities. The schema is checked on each database address listed in `TEST_DATABASES` separated by spaces; without the variable on the test database, and an empty variable skips it
- `theme` — only for a theme: it has every template, Twig function, filter and test of the engine theme `adzercms/theme`, a service of `AdzerCMS\Contracts\Ui\Palette` with the color schemes the admin offers for the brand color, which reaches the page as the `--brand` property of its root, the style classes that templates of the other installed `adzercms/*` packages use, and the CSS variables: every [color role](#colors-of-the-theme) and the variables of the engine theme that the `public/` styles of those packages take by `var()` without a fallback

A failed check ends the run with exit code 1 and its name in the last line. Several packages in one call are checked side by side, the way [test suites](../installation.md#git-and-updates) run.

In CI, the module repository calls the module check workflow of the engine:

```yaml
jobs:
  module-check:
    uses: adzercms/adzercms/.github/workflows/module-check.yml@main
```

It creates an instance from `adzercms/skeleton` with every engine module and the module from the repository and runs the check on PostgreSQL, MySQL and MariaDB. If Composer can't resolve the module's requirements, the check fails as `install`.

Once a version is published on Packagist or in the AdzerCMS collection on OPOTOPO, the engine checks it the same way within a day; a paid version — once the engine has access to its archive. A version that passes gets the verified mark in the module catalog of every site. Each commit is checked once, and the mark stays while the version is published.

## Migrations

```sh
bin/console doctrine:migrations:generate --namespace='Acme\Shop\Migrations'
```

The generated class won't run until you fill it in. Describe tables with DBAL `Table` objects and the `$this->platform` SQL instead of SQL strings — then the module works on MySQL, MariaDB and PostgreSQL. Migrations don't use the module's classes.

An applied migration is remembered by its class name. If the module changes its namespace or a migration moves to another set, it won't run again: the migrations console moves the mark to the migration with the same version number. A committed migration is never changed: an instance that has already applied it won't run it again. So a schema change is always a new migration, and the `pre-commit` hook rejects edits to a committed one. An edit that keeps the SQL the migration runs, such as one for a new release of a library, goes through when the commit names the file by its path from the project root: `ADZERCMS_MIGRATION_EDIT='modules/acme/migrations/Version20260101000000.php' git commit`, several files separated by spaces.

A migration changes only the tables of its own module. When a module hands a table or its rows over to another module it requires, the migration stays in the set of the module that gives them away, and the commit names the file in `ADZERCMS_MIGRATION_HANDOVER`.

## Settings

A service implementing `AdzerCMS\Contracts\Setting\Owner` declares setting fields. Keys of a feature module start with its key in lower case and a dot, keys of a kind module with `<kind>.<module>.`; if a key lacks its prefix or two owners declare the same key, the settings catalog won't build. Values are changed with `bin/console adzercms:setting`.

A module reads values through `AdzerCMS\Core\Setting\Settings`. `within()` tells whether a moment falls in the window of two `Type::Time` fields: from the start up to the end, across midnight when the start is later, and no window when a bound is unset or both are equal.

`settingFields()` reads no data: the static checks call it without a database. A `Type::Choice` field whose variants come from data passes `choices:` a closure; the form and the value check call it.

The settings section of the admin has a menu on the left: the System pages, then a page for each enabled module with fields, titled by the module title in title order. A feature module's page goes under Modules, a kind module's page under Integrations in the group of its kind. The module card in the Extensions section and the heading of the module's admin sections link to its page. `section:` puts fields under a heading, and fields without a section open the page without one. A label fits one line of a column: the setting's name, then the unit after a comma.

A field with `page:` goes to that System page instead of the module page, after the core fields there, such as a choice of a theme's look next to the brand colors on Branding.

## Scheduled jobs

A console command of the module becomes a job of the [scheduler](../installation.md#scheduler) with the `AdzerCMS\Contracts\Schedule\Scheduled` attribute next to `AsCommand`: its argument is a cron expression, and the command takes no arguments. A job runs in its own process; the next run skips it while it's still going, so it needs no lock against itself. Monitoring sees its exit code: return an error only when the work failed; a job of a module that is switched off or not set up yet has nothing to do and succeeds. An invalid expression stops the container build.

## Values in texts

A `Type::Markup` text shows the current value of `{{module.key}}` wherever it's written outside code, and a text with an unknown value isn't saved. The `core` section holds the absolute addresses of the cabinet home, registration, password reset and profile and the date of the documents' edition in force. A module adds its own section with a service implementing `AdzerCMS\Contracts\Text\ValueSection` in its bundle namespace: `values()` returns public values only — a string, a number or a list of them, which the text joins with commas; addresses are absolute and only of the pages open with the current settings, sums are decimal strings. The section goes under the module key in lower case.

## Real-time page updates

A part of a page that changes without the user doing anything is a live block: an element with an `id` and the `data-live` attribute. With the `realtime` module installed, a service implementing `AdzerCMS\Realtime\LiveEntities` declares the entities whose changes refresh live blocks. `fields()` maps an entity class to the fields whose changes count; an empty list means any change. `owner()` names the user whose pages refresh, and `staff()` refreshes the operators' pages as well. Creating and removing a declared entity always counts. A menu item counter is a live block of the panel, so a module with a counter declares the entities it counts. The module lists `adzercms/realtime` in `suggest` and registers the service only when the interface exists:

```php
if (interface_exists(LiveEntities::class)) {
    $container->services()->set(LiveShipments::class)->autowire()->autoconfigure();
}
```

A real-time server module returns `AdzerCMS\Realtime\HubKind::Hub` from `kind()` and implements `AdzerCMS\Realtime\RealtimeHub`. `client()` names its browser client: an ES module in the package's `public/` that exports `connect(settings, event)`. `settings` carries the connection address and token, the channels with their subscription tokens and the `renew(channel)` function, which fetches a new token or `null` when the current sign-in gets none. `event()` is called on a publication and when history is lost.

## Mobile app section

With the `mobile` module installed, a feature module gives the site's mobile app a section of its own with a service implementing `AdzerCMS\Mobile\Section` in its bundle namespace. `data()` returns the section data for JSON; an empty array means there is no section right now. `GET /api/mobile` gives the sections without sign-in in `sections`, under the module keys in lower case. Apps already installed read the answer with their own version, so a section only adds fields and never changes the meaning of the ones it has. The module lists `adzercms/mobile` in `suggest` and registers the service only when the interface exists, the same way as a live block.

A feature module sends a push notification to every device of the app with `AdzerCMS\Mobile\Push::send($title, $body, $data)`; `$data` reaches the app with the notification as a JSON object. The module takes `Push` as an optional constructor argument, `null` by default, so it still works without the `mobile` module. Notifications go out after the response of the request or the end of the console command; tokens of gone devices are dropped on the way and by the scheduled `adzercms:mobile`.

The app hands its push token to `POST /api/mobile/token` with the JSON body `{"token": "..."}`: 204 means the token is kept, 422 that the site's push delivery module doesn't accept it or there is none, 429 that the address went over the limit of public forms.

A push delivery module returns `AdzerCMS\Mobile\PushKind::Delivery` from `kind()`, is enabled by `PUSH_MODULE` and implements `AdzerCMS\Mobile\PushDelivery`. `accepts()` recognizes a token of its service, `portion()` is the most tokens or receipts the service takes in one request. `send()` returns `Tickets`: the receipts of the accepted tokens and the tokens of gone devices. `receipts()` answers `true` for a receipt of a gone device and `false` for any other receipt the service answered; a receipt without an answer is left out. When the service fails, both throw `AdzerCMS\Mobile\PushFailed` with the reason: `Push` writes it to the application log as an error and goes on with the next portion, `adzercms:mobile` prints it and leaves the receipts for its next run.

## Catalog for OPOTOPO

With the `opotopo` module installed, a feature module offers its catalog for sale on [OPOTOPO](../modules.md#sell-on-opotopo) through a service implementing `AdzerCMS\Opotopo\Catalog`:

- `name()` — the catalog name, unique among the modules; the `--catalog` option of `adzercms:opotopo` takes it
- `mapping()` — which record values become the listing fields, the OPOTOPO category, attributes, images, the 3D model and variants, in the format of the [PHP client](https://opotopo.com/en/knowledge/developers/klient-na-php)
- `records()` — the catalog items built by `AdzerCMS\Opotopo\Records::record()` from a key that never changes for the item and its values by the paths of the mapping. A media value that isn't an `http://` or `https://` address is a path to a file in the site's files directory

The module lists `adzercms/opotopo` in `suggest` and registers the service only when `AdzerCMS\Opotopo\Catalog` exists, the same way as a live block.

## PDF documents

A module makes a PDF document from a Twig template that extends `@Core/document/page.html.twig`: the page sets the sheet margins, its `styles` block takes the document's own styles and its `body` block the markup. The root element of the document carries the `doc` class, which gives the base font and colors. A page of the admin or the cabinet shows the same document as the rendered template in the `srcdoc` of an `iframe` inside a `doc-sheet` box, so the styles of the theme do not reach it: `data-fit` on the frame sizes it to the document, and a button with `data-print` set to the frame selector prints the frame. Resources of the markup, such as images, go as `data:` addresses. `AdzerCMS\Core\Ui\PdfDocuments` turns the template into a file through the selected PDF module, and `PdfDocuments::response()` answers it with the file name and its ASCII fallback, opened in the browser or downloaded. Without a PDF module `available()` is false: a module that can live without documents hides its document action, one that can't requires `adzercms/pdf-implementation`.

## Site design

A site design is a module of the `design` kind: it provides `adzercms/design-implementation`, and its bundle's `kind()` returns `CoreKind::Design`. Its templates answer to `@Design`, and the theme's `templates/site` directory is the last path of that namespace, so a design template replaces the theme's site template of the same name and the rest stay the theme's. The site frame is `@Design/layout.html.twig` with the `title`, `meta` and `page` blocks: public pages of feature modules and the 4xx error page extend it. A design on the frame of the theme extends `@Theme/site/layout.html.twig`, adds its styles after `parent()` in the `styles` block and draws its `header` and `footer` blocks; `scheme` of `@Theme/_brand.html.twig` takes the logo of the other theme for a header of its own color scheme, and the blocks of `@Theme/_entry.html.twig` change the look of the sign-in link. A design frame of its own puts the importmap and the fragments of `Fragment::HEAD` into the head and the fragments of `Fragment::END` at the end of the body, shows the messages of an action after a redirect with the theme's `@Theme/_toasts.html.twig` and `showToasts()` of the `adzercms/toasts` importmap module, puts `page_head().title`, the title the owner gave the page of a module, in the `<title>` in place of the `title` block when it is set, and ends the `<title>` with `brand.titleEnding`, the ending of the site page titles set on Branding. Its footer copyright takes `brand.years`: the current year, or the first year set on Branding up to the current one. A design set in the theme's Golos Text includes `@Theme/_fonts.html.twig`, the preload and the `@font-face` styles of the theme font, instead of a copy of the font files. The styles of a design take the font of the texts from the CSS variable `--font` and the font of the headings from `--font-display`: the font an owner chooses for a block in the page builder takes the place of both in that block. A frame whose header stays at the top of the window on scroll sets its height in the CSS variable `--pinned`: a block the owner pins to the top stands under the header. The height of a panel fixed to the bottom of the window goes in `--docked`: a block pinned to the bottom stands above it.

A frame without the styles of the theme includes `@Theme/_components.html.twig` before its own styles: the gallery, the enlarged photo and the tooltip that the blocks of the page builder take from the theme. The colors and radii of these components and of the free block are CSS variables of the theme, such as `--primary`, `--surface`, `--text`, `--backdrop` and `--radius-lg`: the design sets them on `.site-free` and `.zoom`.

The frame draws the site menu with its own markup from the `site_menu()` Twig function: a list of `SiteLink` with `label`, `url`, `current`, `external`, which opens the link in a new tab, and the optional `icon`, the name of a glyph of `@Theme/_icons.html.twig`, and `count`. A section takes both from its `MenuItem`; the owner sets an icon of an item on the Menu tab. The sections of the modules are arranged by the instance's only `SiteMenu` service, the Menu tab of the pages module, which mixes them with pages and links; without it the menu is the sections by weight. A page with a menu of its own, such as the show of a builder project, hands its `SiteLink` list to `AdzerCMS\Core\Ui\SiteNav::replace()` with its request, and `site_menu()` gives that list instead.

A route that search engines must not index, such as a preview, carries the default `AdzerCMS\Core\Seo\Unindexed::ROUTE` set to `true`: its answer gets the `X-Robots-Tag: noindex, nofollow` header whatever the frame. A route whose address carries a key that acts or opens private data without a login, such as a link of a letter, carries the default `AdzerCMS\Core\Security\KeyedAddress::ROUTE` set to `true`: besides that header its page has no analytics counters, and `Referrer-Policy: strict-origin` keeps the address from the counters of the next page.

A public page of a module declared by its `Pages` service gives `@Theme/_seo.html.twig` its own `title` and `description` as plain text, not as `block('title')`: the text of a block is already escaped. The instance's only `PageTexts` service, the SEO tab of the pages module, replaces both with the texts of the owner.

A public page of a module tells search engines its place on the site. The controller passes the links below the home page, each with a `name` and an absolute `url`, to `AdzerCMS\Core\Seo\Breadcrumbs::trail()`, which puts the home page first under the site name. The template adds `...trail_schema(trail)` to the `schema` list of `@Theme/_schema.html.twig`: a `BreadcrumbList`, or the `WebSite` and `Organization` of the brand when the owner has made this page the home page of the site. The owner picks the home page in the general settings from the pages that `Pages` services declare without parameters: the page then opens at `/`, `path()` and `url()` give that address, and the path of the route redirects to it. A page below its section, such as a product of the shop, also shows the same links to the reader: `@Theme/_crumbs.html.twig` with `trail` in the `eyebrow` block of `@Theme/_section.html.twig`.

A design replaces a template of another module with the file of the same name under its `templates/bundles/<Bundle>/`, such as `templates/bundles/PagesBundle/blocks/lead.html.twig`; the original stays reachable as `@!Pages/blocks/lead.html.twig`. A section of the design's layout that no block type of the feature modules expresses is a block type of the design itself, a service of `AdzerCMS\Pages\Block`. `category()` of the type picks the group of the page builder's library, `icon()` names an icon of `@Theme/_icons.html.twig`; the library draws the preview by the template of the type with a sample of its fields. The order inside a category is the `priority` of `#[AsTaggedItem]`. A block template, its replacement in a design included, puts the `id` of its context on its root element, as `@Theme/_section.html.twig` does: the block style of the page targets the block by it. The tag whose content is the value of one text field carries `field_mark()` of that value, as in `<h3{{ field_mark(point.title) }}>{{ point.title }}</h3>`: the page builder lets the owner change such a text on the canvas, visitors get no extra markup. A block type with styles or a script of its own implements `AdzerCMS\Pages\Equipped`: `head()` names a template with their tags, a page includes it once and only when it shows such a block, the canvas of the page builder always does.

A button of a public page, a link or a form button, carries the `button` class, a lesser one also `secondary`: a design styles the class and leaves the bare `button` tag to its own markup. A product card of a design's own takes the purchase from `@Shop/_buy.html.twig` with the `product`, the `class` of the button and `card` set to `true` when the visitor comes back to the element with the ID `product-<id>`; `shop_products(<number>)` gives the first products of the shop page.

A gallery of a public page is `@Theme/_gallery.html.twig` in an `embed` with the list of `slides`: the `slide` block draws a frame, the `mark` block — the content of its button, such as a thumbnail. `label` of a slide, a translatable text, names the button, `marks` is the class of the row of buttons in place of the dots. The element around the gallery carries the `data-gallery` attribute and a CSS grid with the `stage` area of the frames and the `marks` area of the buttons. A link to a picture with the `data-zoom` attribute opens it over the page, a link inside a gallery — along with the other pictures of the gallery.

## Moderation

What a user hands in for the operator to show, such as an extension catalog entry, is an entity implementing `AdzerCMS\Core\Moderation\Moderated` with a `Decision` column: pending, published, rejected or withdrawn. The operator's decision goes through `AdzerCMS\Core\Moderation\Moderation::decide()`: it takes only the decisions `Decision::next()` of the current one leads to, refuses a rejection and a withdrawal without a reason, saves the entity and sends the author the `DecisionNotice` of the entity's `decisionNotice()`: the user, the module's event, the subject of its idempotency key with the module prefix and the context of the event template, which also gets the `reason`. Which decision a new entity starts with and what an edit of a decided one does are rules of the module.

## Contracts

`adzercms/contracts` follows SemVer: a breaking change to a contract ships only in a new major version. The kinds and events of a feature module are contracts of its own package.

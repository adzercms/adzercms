# Writing a module

English | [Русский](module-development.ru.md)

If your site lacks a feature, you can add it with a module of your own and leave the code of AdzerCMS as it is. This guide is for developers who know PHP and Symfony. Follow the first section step by step and you'll have a working module: the administrator enters the opening hours of the company in the settings, and visitors see them on a page of the site.

## Your first module

You need an AdzerCMS site on your computer. If you don't have one yet, [install it](installation.md#a-site-on-your-computer). Run all commands in the directory of the site.

### 1. Create a module from the template

```sh
composer create-project adzercms/module-skeleton modules/hours --stability=dev --no-install
```

The command asks a few questions. Answer them like this:

- `Package name`: `acme/hours`. This is the name of the Composer package: your company goes before the slash, the module after it
- `Namespace` and `Bundle class`: press Enter to accept `Acme\Hours` and `HoursBundle`
- `Module title, in English`: `Opening hours`. `Module title, in Russian`: `Часы работы`. The administrator sees the title in the settings
- `What the module does, in English`: `Shows the opening hours on a page of the site`. `What the module does, in Russian`: `Показывает часы работы на странице сайта`. The administrator sees this text in the list of extensions

The `modules/hours` directory now holds a module that works but does nothing yet. If you interrupted the questions, run `php setup.php` in this directory to answer them again.

### 2. Enable the module

Composer finds the package in the `modules/` directory of the site:

```sh
composer require acme/hours:@dev
```

Then add the module to the `MODULES` list in the `.env` file. The name of a module is the class of its bundle without the word `Bundle`:

```dotenv
MODULES=Hours
```

### 3. Start the site in development mode

```sh
APP_ENV=dev vendor/bin/adzercms-serve 127.0.0.1:8080
```

Open `http://127.0.0.1:8080/admin` and sign in. Your module is at the end of the list in the "Extensions" section, its state is "Active".

In development mode you change a file, reload the page and see the result. If there is an error, the page shows where it is. Without `APP_ENV=dev` the site runs from a build: new pages and texts don't appear until [the next build](maintenance.md#change-the-site), and a class whose constructor you've changed breaks the pages that use it. So don't edit a module right on a site that has visitors.

### 4. Add a setting

Create `modules/hours/src/HoursSettings.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours;

use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Contracts\Setting\Owner;
use AdzerCMS\Contracts\Setting\Type;
use AdzerCMS\Core\Setting\Settings;

use function Symfony\Component\Translation\t;

final readonly class HoursSettings implements Owner
{
    private const LINES = 'hours.lines';

    public function __construct(private Settings $settings)
    {
    }

    public function settingFields(): array
    {
        return [new Field(self::LINES, t('hours.setting.lines'), Type::Lines)];
    }

    /** @return list<string> */
    public function lines(): array
    {
        return $this->settings->lines(self::LINES);
    }
}
```

- `settingFields()` lists the fields of the module. The site finds this class by the `Owner` interface and draws the fields in the admin panel itself
- `hours.lines` is the name of the setting. It must start with the name of the module in lowercase and a dot, otherwise the settings section fails with an error
- `Type::Lines` is a field of several lines. `Settings::lines()` returns them as a list
- `hours.setting.lines` is the key of a translation. You'll write the text itself in step 6

You don't have to register the class. The bundle from the template makes a service of every class in `src/`, except those in `src/Entity/`.

### 5. Add a page

Create the controller, `modules/hours/src/Controller/HoursController.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours\Controller;

use Acme\Hours\HoursSettings;
use AdzerCMS\Core\Site\Hosts;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class HoursController extends AbstractController
{
    public const PAGE = 'hours';

    #[Route('/hours', name: self::PAGE, defaults: [Hosts::ROLE => Hosts::SITE], methods: ['GET'])]
    public function page(HoursSettings $settings): Response
    {
        return $this->render('@Hours/page.html.twig', ['hours' => $settings]);
    }
}
```

`Hosts::SITE` means that this is a page of the public site. If the customer account area is on another domain, the page opens only on the domain of the site.

Create the template, `modules/hours/templates/page.html.twig`:

```twig
{% extends '@Design/layout.html.twig' %}

{% block title %}{{ 'hours.title'|trans }}{% endblock %}

{% block page %}
{% embed '@Theme/_section.html.twig' with {heading: 'hours.title'|trans, level: 1} %}
    {% block content %}
        <ul>
            {% for line in hours.lines %}<li>{{ line }}</li>{% endfor %}
        </ul>
    {% endblock %}
{% endembed %}
{% endblock %}
```

The header, the menu and the footer come from `@Design/layout.html.twig`, a section with a heading comes from `@Theme/_section.html.twig`. When the owner of the site picks another theme, your page changes together with the rest of the site. `@Hours` is the `templates/` directory of your module.

### 6. Write the texts

The site speaks to each visitor in English or Russian, so the code holds only keys, and the texts are in translation files. Create `modules/hours/translations/messages+intl-icu.en.xlf`:

```xml
<?xml version="1.0" encoding="utf-8"?>
<xliff xmlns="urn:oasis:names:tc:xliff:document:2.0" version="2.0" srcLang="en" trgLang="en">
  <file id="messages.en">
    <unit id="hours.setting.lines">
      <segment>
        <source>hours.setting.lines</source>
        <target>Opening hours, each day on a new line</target>
      </segment>
    </unit>
    <unit id="hours.title">
      <segment>
        <source>hours.title</source>
        <target>Opening hours</target>
      </segment>
    </unit>
  </file>
</xliff>
```

Copy it to `messages+intl-icu.ru.xlf`, replace `trgLang="en"` with `trgLang="ru"` and `messages.en` with `messages.ru`, and translate the text inside each `<target>`. The keys in both files must be the same.

### 7. Add a link to the menu

Create `modules/hours/src/HoursLink.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours;

use Acme\Hours\Controller\HoursController;
use AdzerCMS\Contracts\Ui\MenuItem;
use AdzerCMS\Contracts\Ui\SiteSections;

use function Symfony\Component\Translation\t;

final readonly class HoursLink implements SiteSections
{
    public function __construct(private HoursSettings $settings)
    {
    }

    public function sections(): array
    {
        return [] === $this->settings->lines() ? [] : [new MenuItem(HoursController::PAGE, t('hours.title'), 500)];
    }
}
```

`500` is the weight of the link: a link with a smaller weight comes first. While the opening hours are empty, the method returns no links, and visitors don't get to an empty page.

Now try the module. In the admin panel open "Settings", then "Opening hours" in the "Modules" group. Enter two lines, `Mon–Fri 10:00–20:00` and `Sat 11:00–18:00`, and save them. The menu of the site gets an "Opening hours" link, and the page at `http://127.0.0.1:8080/hours` shows both lines.

### 8. Declare the dependencies

The code uses packages that aren't in the `composer.json` of the module yet. The check of the site finds them:

```sh
vendor/bin/adzercms-check
```

The check calls such packages shadow dependencies. Add them to `require` in `modules/hours/composer.json`:

```json
"require": {
    "php": ">=8.4",
    "adzercms/contracts": "^1.0",
    "adzercms/core": "^1.0",
    "adzercms/theme-implementation": "^1.0",
    "symfony/dependency-injection": "7.4.*",
    "symfony/framework-bundle": "7.4.*",
    "symfony/http-foundation": "7.4.*",
    "symfony/routing": "7.4.*",
    "symfony/translation": "7.4.*"
}
```

`adzercms/theme-implementation` means "any theme". The check doesn't look into templates, so add this line yourself, otherwise the tests of the module start without a theme and the page fails to open.

Pass the change to `composer.lock` of the site. Without this step the hook refuses the commit:

```sh
composer update acme/hours
```

### 9. Write a test

Create `modules/hours/tests/HoursPageTest.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours\Tests;

use Acme\Hours\HoursSettings;
use AdzerCMS\Core\Setting\Settings;
use AdzerCMS\Core\Tests\SchemaTestCase;

final class HoursPageTest extends SchemaTestCase
{
    public function testPageShowsHoursFromSettings(): void
    {
        [$field] = self::service(HoursSettings::class)->settingFields();
        self::service(Settings::class)->save($field, "Mon–Fri 10:00–20:00\nSat 11:00–18:00");

        $page = $this->client->request('GET', '/hours');

        self::assertResponseIsSuccessful();
        self::assertSame(['Mon–Fri 10:00–20:00', 'Sat 11:00–18:00'], $page->filter('main li')->extract(['_text']));
    }
}
```

Tests run on the site, so tell the site about them once for each module:

1. In `composer.json` of the site, add the namespace of the tests to `autoload-dev`:

   ```json
   "autoload-dev": {
       "psr-4": {
           "Acme\\Hours\\Tests\\": "modules/hours/tests/",
           "AdzerCMS\\Core\\Tests\\": "vendor/adzercms/core/tests/"
       }
   }
   ```

2. In `phpunit.dist.xml` of the site, add a suite before `<extensions>`. The name of the suite is the name of the module:

   ```xml
   <testsuites>
       <testsuite name="Hours">
           <directory>modules/hours/tests</directory>
       </testsuite>
   </testsuites>
   ```

3. Create an empty database for the tests and write its address to [`.env.test.local`](maintenance.md#check-updates-with-tests). Don't use the database of the site here: before each run the tests delete all tables.
4. Run the tests:

   ```sh
   composer dump-autoload
   bin/phpunit --testsuite Hours
   ```

### 10. Publish the module

If only your site needs the module, commit `modules/hours` together with the other changes of the site. The hook checks the module, runs its tests and builds the site. The server gets the module [the same way as any other change](maintenance.md#change-the-site).

If you want to share or sell the module, run the [module check](#module-check), put the contents of `modules/hours` into a git repository of its own and [publish it in the catalog of extensions](../packages/extensions/docs/publishing.md).

## Other tasks

- [Add a page, a tab or a block to the admin panel and the customer account area](module-development/admin-and-account.md)
- [Show dates and prices, accept a file, show photos, connect styles and a map](module-development/page-elements.md)
- [Add settings of any type, keep records in the database, run code on a schedule](module-development/data.md)
- [Send SMS through your company, add a captcha, an analytics counter or another PDF converter](module-development/services.md)
- [Let people sign in through another service, open the account area in a messenger](module-development/sign-in.md)
- [Open sign-up, create users from code, restrict the administrator](module-development/users.md)
- [Send notifications to customers and administrators, deliver them your own way, answer messages sent to a bot](module-development/notifications.md)
- [Publish what customers send, such as reviews, only after a check](module-development/moderation.md)
- [Make invoices, tickets and other PDF documents, print them and send them by email](module-development/pdf.md)
- Charge money from a customer's balance: describe the operation with a class that implements `AdzerCMS\Balance\LedgerKind`, return it from `AdzerCMS\Balance\LedgerKinds::kinds()` and call `AdzerCMS\Balance\Ledger::record()` with a negative amount
- [Show new data on open pages without reloading](module-development/realtime.md)
- [Show data in a mobile app, send push notifications to phones](module-development/mobile-app.md)
- [Sell the goods and services of the module on the OPOTOPO marketplace](module-development/opotopo.md)
- [Help search engines find the page, give it a title and a description](module-development/search-engines.md)
- [Change the look of the site: the header, the fonts, the pages of other modules, blocks of your own](module-development/site-design.md)

## What's in a module

| Path | What it's for |
|---|---|
| `composer.json` | the name, the description and the dependencies of the module |
| `src/<Name>Bundle.php` | the bundle, the class that connects the module to the site |
| `src/Controller/` | controllers. The site takes their routes from the `#[Route]` attributes |
| `src/Entity/` | Doctrine entities. Start the names of the tables with the name of the module |
| `migrations/` | migrations that create the tables |
| `templates/` | Twig templates, `@<Name>` in the code |
| `translations/` | texts in English and Russian |
| `public/` | styles, scripts and images. A template gets the address of a file with `asset('bundles/<name>/<file>')`, the name of the module is in lowercase |
| `tests/` | PHPUnit tests |

You don't have to connect any of these directories yourself: when the module is enabled, the site finds them.

All modules of a site share the names of routes, tables, settings and translation keys. Start them with the name of your module, and they won't clash with another one.

## `composer.json` of a module

The template fills this file with your answers. This is what the site takes from it:

- `type`: always `adzercms-module`. By this type the site tells modules from other packages
- `extra.adzercms.bundle`: the class of the bundle. Two modules with the same bundle name can't be installed on one site: the build stops with an error
- `extra.adzercms.title`: the name of the module in English and Russian
- `description` and `extra.adzercms.description`: what the module does. The first field is in English, the second one holds the translation
- `extra.adzercms.categories`: up to three categories that help find the module in the catalog, such as `["commerce", "marketing"]`. All of them are listed in [`AdzerCMS\Contracts\Module\Category`](../packages/contracts/src/Module/Category.php). A module without a category goes to "Other"

If the title or the description is missing in one of the languages, `vendor/bin/adzercms-check` reports an error.

### Dependencies

List every package and every PHP extension the code of the module uses in `require`, even if another package has already installed it. When that package stops using it, Composer removes it, and your module breaks.

- If the module works only together with another module, add the package of that module to `require`. When the administrator installs or updates your module from the admin panel, the site enables both. When modules are enabled by hand, both names must be in `.env`, otherwise the build stops
- If the module needs any module of some kind, add the kind to `require`. For example, a page needs a theme, but it doesn't matter which one: `"adzercms/theme-implementation": "^1.0"`. The other kinds are named the same way: `adzercms/sms-implementation`, `adzercms/pdf-implementation`
- If the module can work with another package but doesn't need it, add the package to `suggest`
- If only the tests need a module, add it to `require-dev` of your module. Composer doesn't read this section of an installed package, so also run `composer require --dev <package>` on the site

The check only looks at PHP classes. If a package is used only in a template or in the settings of the bundle, the check says that the package is unused. In this case create `composer-dependency-analyser.php` in the root of the module:

```php
<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

return (new Configuration())->ignoreErrorsOnPackages(['symfony/asset'], [ErrorType::UNUSED_DEPENDENCY]);
```

## Tests

`bin/phpunit --testsuite Hours` enables your module, the modules from its `require` and `require-dev` and one module of each kind it needs. The other modules of the site are off, so you'll notice if your module can't work without one of them.

If several modules of the same kind are installed, for example two themes, the tests take the one enabled in `.env`.

The core has ready-made classes for tests in the `AdzerCMS\Core\Tests` namespace:

- `SchemaTestCase` is the base class of a test with a database. It creates the tables and undoes the changes of each test. `$this->client` opens pages, `self::service()` returns a service, `$this->em` is the Doctrine entity manager
- `HttpAnswers` answers instead of external services: pass the answers to its `respond()` method, and the code of the module gets them instead of sending requests

If the module has entities, add a test of the core that compares them with the migrations to the suite. It fails when you change an entity and forget the migration:

```xml
<testsuite name="Hours">
    <directory>modules/hours/tests</directory>
    <file>vendor/adzercms/core/tests/Schema/MigrationsTest.php</file>
</testsuite>
```

If a test needs a service that the site doesn't have, for example a replacement of a payment service, describe it in `modules/hours/tests/services.php`. The site reads this file only in tests.

## Module check

`vendor/bin/adzercms-check` checks the code of the whole site quickly. Before you publish a module, also run the full check of the module. It takes the database from `.env.test.local` and deletes its tables, just like the tests:

```sh
bin/php vendor/bin/adzercms-module-check acme/hours
```

The check goes through the steps below and stops at the first one that fails. The last line of the output names it: `module check failed: routes`.

- `build`: the site builds with the module
- `catalogs`: every key in the code has a text, the texts are in both languages, and `composer.json` has the title and the description
- `routes`: the module doesn't name routes of the admin panel and of the customer account area directly. The owner of a site can replace both, so [make links another way](module-development/admin-and-account.md#link-to-pages-of-the-admin-panel-and-the-account-area)
- `audit`: packages that come to the site with your module have no known vulnerabilities
- `phpstan`: PHPStan finds no errors in `src/`
- `psalm`: Psalm makes sure that data from a request doesn't get into SQL, a shell command or a file path unchecked. Two cases need a class of the core. Return plain text as `AdzerCMS\Core\Http\TextResponse`: Psalm takes the body of a usual `Response` for HTML. Pass the address of a server entered by a person through `AdzerCMS\Core\Account\Hostname::host()`: the method returns a domain name or an IP address, and `null` for anything else
- `boundary`: the module doesn't replace services, routes, console commands and translations of other packages, and its migrations change only its own tables
- `theme`: only for themes, the theme has all the templates and styles the pages of modules use

To check the database on several servers, list their addresses in the `TEST_DATABASES` environment variable, separated by spaces.

### In CI

The template has the `.github/workflows/ci.yml` file. When the module is in its own GitHub repository, the check runs on every push. It installs a new site with all modules of the engine and yours and uses PostgreSQL, MySQL and MariaDB. If Composer can't install your module next to the modules of the engine, the check fails with `install`.

After you publish a version, AdzerCMS checks it once more within a day. If the check passes, the version gets the "verified" mark in the list of extensions of every site.

## Compatibility

Interfaces for modules are in the `adzercms/contracts` package. They change in an incompatible way only in a new major version, so `"adzercms/contracts": "^1.0"` protects the module from such a change. If other modules use your module, keep the same rule for its own interfaces.

# Writing a module

English | [Русский](module-development.ru.md)

Instructions for writing a module, a feature of your own for an AdzerCMS site. You need to know PHP and Symfony and have [a site on your computer](installation.md#a-site-on-your-computer).

The example is a module with the opening hours of a company: the administrator enters them in the settings, visitors see them on a page of the site. Run the commands in the directory of the site.

## Create the module

1. Create the module from the template:

   ```sh
   composer create-project adzercms/module-skeleton modules/hours --stability=dev --no-install
   ```

   Answer the questions:

   - `Package name`: `acme/hours`, your company and the name of the module
   - `Namespace`: press Enter
   - `Bundle class`: press Enter
   - `Module title, in English`: `Opening hours`
   - `Module title, in Russian`: `Часы работы`
   - `What the module does, in English`: `Shows the opening hours on a page of the site`
   - `What the module does, in Russian`: `Показывает часы работы на странице сайта`

   If you've made a mistake, delete `modules/hours` and create the module again.

2. Install the module and turn it on:

   ```sh
   composer require acme/hours:@dev
   echo 'MODULES=Hours' >> .env
   ```

   `Hours` is the class of the bundle without the word `Bundle`. If `.env` already has a `MODULES` list, add the name to it after a comma.

3. Start the site in development mode:

   ```sh
   APP_ENV=dev vendor/bin/adzercms-serve 127.0.0.1:8080
   ```

4. Open `http://127.0.0.1:8080/admin`, sign in and go to "Extensions". Your module is at the end of the list, its state is "Active".

In development mode you see a change of the code as soon as you reload the page, and an error is shown with its place in the code. Without `APP_ENV=dev` the site runs from a build and takes changes only at [the next one](maintenance.md#change-the-site), so don't edit a module on a server with visitors.

## Write the texts

The site speaks English and Russian, so the code holds only the keys of texts, and the texts are in translation files.

1. Create `modules/hours/translations/messages+intl-icu.en.xlf`:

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

2. Create `modules/hours/translations/messages+intl-icu.ru.xlf` with the same keys:

   ```xml
   <?xml version="1.0" encoding="utf-8"?>
   <xliff xmlns="urn:oasis:names:tc:xliff:document:2.0" version="2.0" srcLang="en" trgLang="ru">
     <file id="messages.ru">
       <unit id="hours.setting.lines">
         <segment>
           <source>hours.setting.lines</source>
           <target>Часы работы, каждый день с новой строки</target>
         </segment>
       </unit>
       <unit id="hours.title">
         <segment>
           <source>hours.title</source>
           <target>Часы работы</target>
         </segment>
       </unit>
     </file>
   </xliff>
   ```

Start the keys with the name of the module: they are shared by all modules of the site.

## Add a setting

1. Create `modules/hours/src/HoursSettings.php`:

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

   The name of the setting, `hours.lines`, starts with the name of the module in lowercase and a dot, otherwise the settings open with an error.

2. Open "Settings" in the admin panel. The "Modules" group has a new item, "Opening hours".
3. Enter `Mon–Fri 10:00–20:00` and `Sat 11:00–18:00`, each on its own line, and save.

You don't have to register classes from `src/`. The site finds this one by the `Owner` interface and draws the field itself. A field for a number, a password, a choice from a list and others are in [Settings, tables and scheduled tasks](module-development/data.md).

## Add a page

1. Create the controller, `modules/hours/src/Controller/HoursController.php`:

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

   `Hosts::SITE` marks a page of the public site: if the customer account area is on another domain, the page doesn't open there.

2. Create the template, `modules/hours/templates/page.html.twig`:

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

   `@Design/layout.html.twig` draws the header, the menu and the footer, `@Theme/_section.html.twig` draws a section with a heading. With another theme your page changes together with the rest of the site.

3. Open `http://127.0.0.1:8080/hours`. The page shows both lines from the settings.

## Add a link to the menu

1. Create `modules/hours/src/HoursLink.php`:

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

   `500` is the weight: links with a smaller weight come first. While the opening hours are empty, there is no link.

2. Reload the page of the site. The menu has an "Opening hours" link.

## Declare the dependencies

1. Check the code. The packages the module uses without naming them in its `composer.json` are listed as shadow dependencies:

   ```sh
   vendor/bin/adzercms-check
   ```

2. Add them to the `composer.json` of the module and to the `composer.lock` of the site:

   ```sh
   composer require --working-dir=modules/hours --no-update 'adzercms/core:^1.0' 'adzercms/theme-implementation:^1.0' 'symfony/framework-bundle:7.4.*' 'symfony/http-foundation:7.4.*' 'symfony/routing:7.4.*' 'symfony/translation:7.4.*'
   composer update acme/hours
   ```

   `adzercms/theme-implementation` means any theme. The check doesn't look into templates and says nothing about it.

3. Check the code again. Now there are no errors.

## Write a test

1. Create `modules/hours/tests/HoursPageTest.php`:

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

2. Add the namespace of the tests to `autoload-dev` in the `composer.json` of the site:

   ```json
   "autoload-dev": {
       "psr-4": {
           "Acme\\Hours\\Tests\\": "modules/hours/tests/",
           "AdzerCMS\\Core\\Tests\\": "vendor/adzercms/core/tests/"
       }
   }
   ```

3. Add a test suite to `phpunit.dist.xml` of the site before `<extensions>`. Its name is the name of the module:

   ```xml
   <testsuites>
       <testsuite name="Hours">
           <directory>modules/hours/tests</directory>
       </testsuite>
   </testsuites>
   ```

4. Create a database for the tests. Don't give them the database of the site: the tests delete all tables before each run:

   ```sh
   createdb --template=template0 --encoding=UTF8 --locale-provider=icu --icu-locale=und my-site-test
   echo "DATABASE_URL=\"postgresql://$USER@localhost/my-site-test?host=/run/postgresql&charset=utf8\"" > .env.test.local
   ```

5. Run the tests:

   ```sh
   composer dump-autoload
   bin/phpunit --testsuite Hours
   ```

   The last line is `OK`.

## Publish the module

A module for your site only is committed together with the site. The hook checks it, runs its tests and builds the site:

```sh
git add -A
git commit -m 'Opening hours'
```

It gets to the server [like any other change](maintenance.md#change-the-site).

To share or sell the module, put the contents of `modules/hours` into a git repository of its own, run the [module check](#module-check) and [publish the module in the catalog of extensions](../packages/extensions/docs/publishing.md).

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

The site finds these directories itself:

| Path | What it's for |
|---|---|
| `composer.json` | the name, the description and the dependencies |
| `src/<Name>Bundle.php` | the bundle, the class that connects the module to the site |
| `src/Controller/` | controllers, the site takes the routes from the `#[Route]` attributes |
| `src/Entity/` | Doctrine entities |
| `migrations/` | migrations that create the tables |
| `templates/` | Twig templates, `@<Name>` in the code |
| `translations/` | texts in English and Russian |
| `public/` | styles, scripts and images. Their address in a template is `asset('bundles/<name>/<file>')`, the name of the module is in lowercase |
| `docs/` | the guide for the owner of the site: `guide.md` in English, `guide.ru.md` in Russian, screenshots in `images/`. The admin panel opens it by the "Guide" link in the row of the module and on the page of its settings |
| `tests/` | PHPUnit tests |

Start the names of routes, tables, settings and translation keys with the name of the module, otherwise they may clash with another module.

## `composer.json` of a module

The template fills these fields with your answers:

- `type`: always `adzercms-module`, by it the site tells modules from other packages
- `description` and `extra.adzercms.description`: what the module does, in English and in Russian
- `extra.adzercms.title`: the name of the module in both languages
- `extra.adzercms.bundle`: the class of the bundle. Two modules with the same class name can't work on one site, even if their namespaces differ

Before you publish the module, add up to three categories for the catalog yourself: `"categories": ["commerce", "marketing"]` in `extra.adzercms`. All of them are listed in [`AdzerCMS\Contracts\Module\Category`](../packages/contracts/src/Module/Category.php). A module without a category goes to "Other".

If the guide of another module of yours describes the work of this one, name its package in `extra.adzercms.guide`, for example `"guide": "acme/shop"`. The "Guide" link opens it while that module is on.

### Dependencies

List every package and PHP extension the code uses in `require`, even if another package has already installed it. Otherwise the module breaks when that package stops using it.

- If the module needs another module, add its package to `require`. Installing from the admin panel turns both on. In `.env` both names are added by hand, otherwise the build stops
- If any module of some kind will do, add the kind to `require`: `"adzercms/theme-implementation": "^1.0"`, `"adzercms/sms-implementation": "^1.0"`, `"adzercms/pdf-implementation": "^1.0"`
- If the module can do without a package, add the package to `suggest`
- If only the tests need a module, add its package to `require-dev` of your module and run `composer require --dev <package>` on the site: Composer doesn't read `require-dev` of an installed package

`"adzercms/contracts": "^1.0"` protects the module from incompatible changes of the engine interfaces: they come out only in a new major version. If other modules use the interfaces of yours, release their incompatible changes in the same way.

If only a template or the settings of the bundle need a package, the check calls it unused. Create `composer-dependency-analyser.php` in the root of the module:

```php
<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

return (new Configuration())->ignoreErrorsOnPackages(['symfony/asset'], [ErrorType::UNUSED_DEPENDENCY]);
```

## Tests

`bin/phpunit --testsuite Hours` turns on only your module, the modules from its `require` and `require-dev` and one module of each kind it needs. If there are several modules of a kind, such as two themes, the tests take the one from `.env`.

Classes for signing in, sending forms, answers of outside services and other things are listed in [Write a test](engine-development.md#write-a-test) of the engine guide.

If the module has entities, add a test from the core to the suite. It fails if you change an entity and forget the migration:

```xml
<testsuite name="Hours">
    <directory>modules/hours/tests</directory>
    <file>vendor/adzercms/core/tests/Schema/MigrationsTest.php</file>
</testsuite>
```

If a test needs a service the site doesn't have, such as a replacement of a payment service, describe it in `modules/hours/tests/services.php`. The site reads this file only in tests.

## Module check

Before you publish a module, check it in full. Like the tests, the check deletes all tables of the database from `.env.test.local`:

```sh
bin/php vendor/bin/adzercms-module-check acme/hours
```

If all is well, the last line is `module check passed`. Otherwise it names the step that failed, such as `module check failed: routes`:

- `build`: the site doesn't build with the module
- `catalogs`: a key has no text or a text isn't in both languages, or `composer.json` has no title or description
- `routes`: the module names routes of the admin panel or the customer account area. The owner of a site can replace both, [make such links another way](module-development/admin-and-account.md#link-to-pages-of-the-admin-panel-and-the-account-area)
- `audit`: a package that comes with the module has a known vulnerability
- `phpstan`: PHPStan has found an error in `src/`
- `psalm`: data from a request gets into SQL, a shell command, a file path or HTML unchecked. Return plain text as `AdzerCMS\Core\Http\TextResponse`: Psalm takes a usual `Response` for HTML. Pass the address of a server entered by a person through `AdzerCMS\Core\Account\Hostname::host()`: it returns `null` if this isn't a domain name or an IP address
- `boundary`: the module replaces a service, a route, a console command or a translation of another package, or its migration changes a table of another package
- `theme`: a theme lacks a template or a style that pages of modules use

To check the migrations on several servers, list the addresses of their databases in the `TEST_DATABASES` environment variable, separated by spaces.

If the module is in its own repository on GitHub, the same check runs on every push on PostgreSQL, MySQL and MariaDB: the template has `.github/workflows/ci.yml`. It has one more error, `install`: Composer can't install the module next to the modules of the engine.

AdzerCMS checks a published version once more within a day. If the check passes, the version gets the "verified" mark in the list of extensions of every site.

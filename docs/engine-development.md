# Engine development

English | [Русский](engine-development.ru.md)

This guide is for those who change the code of AdzerCMS itself and send pull requests. If you need a new feature only on your own site, you don't have to change the engine: write [a module of your own](module-development.md).

## Getting started

1. Clone the repository and turn the git hooks on:

   ```sh
   git clone https://github.com/adzercms/adzercms.git
   cd adzercms
   composer install
   git config core.hooksPath .githooks
   ```

   Besides the [extensions every site needs](../README.md#requirements), PHP has to have `imagick` and `gd`: the packages of the repository are installed all at once.

2. The root of the repository is a site too, look at your changes on it. Create a database for this site and write the settings into `.env.local` as for [a site on your computer](installation.md#a-site-on-your-computer). Add the modules you want to see: without them the site has no admin panel, no sign-in page and no pages at all:

   ```dotenv
   ADMIN_MODULE=Admin
   CABINET_MODULE=Cabinet
   MODULES=Shop,Pages
   ```

   Then create the tables. Run this command again after you add a module to the list:

   ```sh
   bin/console doctrine:migrations:migrate
   ```

3. Create an administrator as in [Installation](installation.md#install-the-site), run `vendor/bin/adzercms-serve 127.0.0.1:8080` and open `http://127.0.0.1:8080/admin`.
4. For the tests create a second, empty database and write its address into `.env.test.local`, into the `DATABASE_URL=...` line. Don't put the database of the site here: the tests delete all tables before every run.
5. Run the tests and checks:

   ```sh
   bin/phpunit --testsuite Core
   vendor/bin/adzercms-suites Core Theme
   vendor/bin/adzercms-check
   ```

   The first command runs the tests of one package, the second one runs several packages at the same time, [each with a database of its own](maintenance.md#check-updates-with-tests). Without names the second command runs all the tests. The third one checks code style, types, migrations, templates and translations.

## Monorepository

The code of all packages is kept in one repository, in the `packages/<name>/` directories. The classes of a package are in `src/`, their namespace is `AdzerCMS\<Name>\`. The namespace of the tests is `AdzerCMS\<Name>\Tests\`. What the other directories hold is written in [What's in a module](module-development.md#whats-in-a-module).

Almost all packages are modules that can be connected to a site or disconnected from it. The other packages:

- `core` — the core, a site doesn't work without it
- `contracts` — the interfaces the core uses to call modules
- `morphology`, `morphology-ru` and `morphology-en` — a library that finds the base form of Russian and English words, and its dictionaries
- `skeleton` — the template of a new site

If you change dependencies:

- All Symfony packages stay on one LTS version, it is set in `extra.symfony.require`
- Add a JavaScript library to the `importmap.php` file of your package. `composer install` downloads it into `assets/vendor/`. If the library needs other files as well, such as `.wasm`, list them in `importmap-files.php`

A new version comes out for all packages at once: the `main` branch gets a `v<version>` tag. After that each package is published by itself in a separate repository `adzercms/<name>` and on Packagist. For a new package the repository is created when the package gets into `main`. `extra.branch-alias` in `composer.json` of a package holds the next version: `<major>.<minor>.x-dev`.

## Core and modules

The core is responsible for sign-in and accounts, settings, notifications and connecting modules. Everything else is done by modules. There are two sorts of them:

- A feature module adds something new: a shop, invoices, support. A site can have any number of such modules
- A kind module is responsible for one thing and can be replaced by another module of the same kind. For example, you can connect another theme instead of the standard one, or send SMS through SMSPilot or MTS Marketolog. All kinds are listed in `AdzerCMS\Contracts\Module\CoreKind`. A feature module can add a kind of its own: `payments` has added the "payment service" kind, which is why T-Bank and YooKassa are separate modules

The main rule: a site owner can disconnect any module, and the site has to go on working. For this:

- Don't mention a module in the code of the core. The core knows only an interface from `contracts` and calls all modules that implement it. Templates and queries of the core must not contain fields and tables of modules
- For the core to find your class, it's enough to implement the interface. If you declare an interface in a module yourself, add the `#[AutoconfigureTag]` attribute to it
- Start the tables of a module with the name of the module. They can refer to tables of the core, such as the user, but tables of the core can't refer to a module
- Keep values that only the module needs in the classes of the module, not in the configuration of the core
- To put a template of the theme on a page, write `@Theme` and not the name of the package. The page then opens with any theme. `@Admin` and `@Cabinet` work the same way
- Don't draw the menu, the header, buttons and tables on a page of a module yourself, include them from the templates of the theme
- If a module needs a service of the core that itself calls modules, pass this service to the constructor through a closure. Otherwise Symfony reports a circular dependency

When an action can't be done, return an `AdzerCMS\Contracts\Refusal` object. For example, a customer wants to pay an invoice, and the payment service isn't set up. In `Refusal` write the reason and set the page where it can be fixed: the user sees a text with a link. Don't return the reason as a plain string: you can't add a link to a string.

## Code

### Database

- A site can work on MySQL, MariaDB or PostgreSQL. For a query to run on all three, write it in DQL or with the DBAL query builder. Don't use words reserved in SQL, such as `order` or `group`, as names of tables, columns and aliases
- Check the length of values in the form. If a value doesn't fit into a column, any of the three databases returns an error instead of cutting the value
- On a page with a list, load the data with one query for the whole page. A separate query for each row slows the page down when there are many rows
- Keep money in `DECIMAL` columns and calculate it with the `bcmath` functions: `float` numbers lose cents in rounding. There are ready functions of the core to display sums
- Put a migration into the package that owns the table. The version number of a migration must not repeat a number in another package. Don't use constants and classes of the engine in a migration, write the values themselves: a class will change later, but the migration has to work as before. The other rules are in [Create the table](module-development/data.md#2-create-the-table) and [Change a table later](module-development/data.md#change-a-table-later)

### Texts and pages

- Keep all the text a site user sees in the translation files of the package, in English and Russian, in the ICU MessageFormat. Write console messages and errors for developers in English, they don't need a translation
- Add a hidden `_token` field to every form that changes something. It protects from a CSRF attack, when another site sends the form on behalf of your user. Don't use dots in field names: PHP replaces them with underscores
- The browser is forbidden to load scripts, fonts and other files from other domains. If you can't do without another domain, as with a captcha, allow this domain in the module through `ContentSource`
- Write JavaScript in files in `public/` of the package, not in attributes such as `onclick`: the browser doesn't run those. Find the elements you need by `data-*` attributes
- To get the address of a library file such as `.wasm`, write `asset('vendor/<npm package>/<path>')`, and add the file itself to `importmap-files.php`: `['<import name>' => ['<path in the npm package>']]`

### Time, files and the console

- Get the current time through Symfony Clock: `now()` or `DatePoint` in PHP, `now()` in a template. A test can then set any date. For a pause use `sleep()` of the Clock
- Save the files the site creates in the directory from the `adzercms.files_dir` parameter. A file can't be written next to the code on a server
- Save photos through `Photos` and implement `PhotoRecord` in the entity that keeps their names: the engine deletes a file after its name has left the record. A record deleted by a cascade of the database leaves its files behind, so remove such records through Doctrine. To put a photo into a PDF, call `Photos::dataUri()`. If the name of a file changes together with its content, send the file with `ImmutableFileResponse`: the browser remembers it and doesn't load it again
- Pass passwords and keys to a command through stdin. Command arguments are visible in the process list and stay in the console history
- If a scheduled job has done its work, it has to exit with the code `0`, even if another service has reported a problem. Write about the problem in the output. An error code means that the job itself has broken
- If a service remembers data for the time of a request, implement `ResetInterface`, so that the data of one visitor doesn't get into the request of another

## Gates

Before every commit the hook checks the changed files the same way as on [any site](maintenance.md#git-hooks): code style, migrations, templates, translations and secrets. In the repository of the engine the hook also rejects a commit in two more cases:

- You have changed `README.md` or a file in `docs/` and haven't changed the `*.ru.md` translation
- You have changed a file that has an exact copy in `packages/skeleton/` and haven't changed the copy. Both the engine and every new site need these files

`vendor/bin/adzercms-check` checks the whole repository at once. If PHPStan has found an error, fix the code: `ignore` and a baseline aren't used in the project.

When you send a pull request, [CI](../.github/workflows/ci.yml) runs all the checks and tests on MySQL, MariaDB and PostgreSQL and on all supported versions of PHP.

## Tests

Every package has its own test suite, named after the module. All suites are listed in `phpunit.dist.xml`. When you have changed a package, run its tests and the tests of the packages that depend on it. Always give the name of the suite: without `--testsuite` PHPUnit runs only the tests of the core.

How to write tests:

- Put a test into the package it checks. If a test looks for the price of a product on a page, it's a test of the shop, not of the core
- Don't check the markup of a particular theme in tests of the core and the shop: such a test fails with another theme
- If a test needs a kind module, such as a payment service, write a simple replacement and connect it in the `packages/<name>/tests/services.php` file, and for tests of the core in `config/services_test.php`. Which modules are enabled in tests is written in [Tests](module-development.md#tests) of the module guide
- A replacement of an external service has to answer the same way as the real one, errors included. `HttpAnswers` supplies the HTTP answers
- Don't expect the first record to get the ID `1`. Records are deleted after every test, but the numbering goes on
- If a test depends on the date, set the date with the `mockTime()` function. Give the time in the PHP time zone

The tests of the core have ready classes:

- `SchemaTestCase` — the base for a test with a database. The `reread()` method reads a record again after a request has changed it
- `Browser` — signing in, sending forms, uploading files, reading lists and notifications on a page
- `Container` — services, parameters, commands and translated texts
- `Queries` — the `assertListingKeepsItsQueries()` method checks that there are no more database queries when a list has more rows
- `Configuration` — site settings, `Accounts` — accounts, `Delivery` — sent emails and messages

A separate script, `tests/browser/run.sh`, opens all pages of the admin panel and the account area in a browser on a narrow and a wide screen. The script finds broken layout, server errors, errors in the browser console and repeated `id`s. Set the address of the site, the login and the password of an administrator in the `ADZERCMS_URL`, `ADZERCMS_LOGIN` and `ADZERCMS_PASSWORD` variables. The script doesn't send forms that change anything.

If a test behaves strangely:

- A replaced service doesn't work. A service has to be replaced before it is first used, and only once. Between two requests `KernelBrowser` creates the application again, and the replacement is lost: call `disableReboot()`
- A database record doesn't change after a request. You got the record before the request, and the application has been created again since. Read the record once more
- A service used by a Doctrine listener can't be replaced. The listener is created at the first save to the database and remembers the real service
- There is no list on the page. A list is loaded by a separate request, so request it with the fragment header in the test
- An email has been sent, but the counter shows zero. Emails are counted only for the last request, and going to another page resets the counter
- A selector with `:has()` finds nothing. Symfony CssSelector doesn't support it
- A PHPStan error disappears after clearing `tmpDir`. It means the error came from an old cache

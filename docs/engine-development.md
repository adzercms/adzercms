# Engine development

English | [Русский](engine-development.ru.md)

Instructions for changing the code of AdzerCMS, from a copy of the repository to a pull request. You need to know PHP and Symfony and have a Linux computer.

A feature for one site is written as [a module of your own](module-development.md), the engine doesn't have to change for it.

## Prepare a copy

1. Install the programs as for [a site on your computer](installation.md#a-site-on-your-computer) and create two databases, for the site and for the tests:

   ```sh
   sudo -u postgres createuser --createdb $USER
   createdb --template=template0 --encoding=UTF8 --locale-provider=icu --icu-locale=und adzercms
   createdb --template=template0 --encoding=UTF8 --locale-provider=icu --icu-locale=und adzercms_test
   ```

2. Fork [adzercms/adzercms](https://github.com/adzercms/adzercms) on GitHub and download the fork. Replace `<login>` with your GitHub login:

   ```sh
   git clone https://github.com/<login>/adzercms.git
   cd adzercms
   composer install
   git config core.hooksPath .githooks
   ```

3. Write the settings. The root of the repository is a site too, you will see your changes on it. List the modules you are going to work with in `MODULES`:

   ```sh
   cat > .env.local <<END
   APP_SECRET=$(openssl rand -hex 32)
   DEFAULT_URI=http://127.0.0.1:8080
   DATABASE_URL="postgresql://$USER@localhost/adzercms?host=/run/postgresql&charset=utf8"
   ADMIN_MODULE=Admin
   CABINET_MODULE=Cabinet
   MODULES=Shop,Pages
   END
   echo "DATABASE_URL=\"postgresql://$USER@localhost/adzercms_test?host=/run/postgresql&charset=utf8\"" > .env.test.local
   ```

   The tests delete all tables of their database before every run, so don't put the database of the site into `.env.test.local`.

4. Create the tables and the administrator:

   ```sh
   bin/console doctrine:migrations:migrate
   read -rs PASSWORD
   ```

   ```sh
   printf '%s' "$PASSWORD" | bin/console adzercms:admin admin@example.com --stdin
   ```

   The `read` command waits for the password of the administrator: type it and press Enter, it doesn't appear on the screen.

5. Start the site and open `http://127.0.0.1:8080/admin`:

   ```sh
   vendor/bin/adzercms-serve 127.0.0.1:8080
   ```

After you add another module to `MODULES`, run `bin/console doctrine:migrations:migrate` again.

## Make a change

1. Create a branch: `git switch -c <name>`.
2. Change the code and [write a test](#write-a-test). Reload the page in the browser to see the change.
3. Run the tests of the packages you have changed and of those that depend on them:

   ```sh
   git add -A
   vendor/bin/adzercms-suites --changed origin/main
   ```

   `bin/phpunit --testsuite Shop` runs the tests of one package: the name of the suite is the name of the module. Without `--testsuite` only the tests of the core run.

4. Check the code style, types, migrations, templates and translations:

   ```sh
   vendor/bin/adzercms-check
   ```

   Fix a PHPStan error in the code: `ignore` and a baseline aren't used in the project.

5. If users of the engine will notice the change, add a line under `Unreleased` in `CHANGELOG.md`.
6. Commit the change, push the branch and open a pull request:

   ```sh
   git commit
   git push -u origin HEAD
   ```

[CI](../.github/workflows/ci.yml) runs all the tests on MySQL, MariaDB and PostgreSQL and on all supported versions of PHP. The requirements for commits and pull requests are in [CONTRIBUTING.md](../CONTRIBUTING.md).

A commit doesn't go through if:

- the changed files have errors that [the hook of any site](maintenance.md#git-hooks) checks for
- you have changed `README.md` or a file in `docs/` but not its translation `*.ru.md`
- you have changed a file that has an exact copy in `packages/skeleton/` but not the copy. Both the engine and every new site need such a file

## Where things are

Each package is a directory, `packages/<name>/`. The classes are in `src/` with the namespace `AdzerCMS\<Name>\`, the tests are in `tests/` with `AdzerCMS\<Name>\Tests\`. The other directories are described in [What's in a module](module-development.md#whats-in-a-module).

Almost all packages are modules that the owner of a site turns on and off. The others:

| Package | What it is |
|---|---|
| `core` | the core: sign-in and accounts, settings, notifications, connecting modules |
| `contracts` | the interfaces the core uses to call modules |
| `morphology`, `morphology-ru`, `morphology-en` | a search for the base form of Russian and English words and its dictionaries |
| `skeleton`, `module-skeleton` | the templates of a new site and a new module |

There are two sorts of modules:

- A feature module adds something new: a shop, invoices, support. A site can have any number of them
- A kind module is responsible for one thing and is replaced by another module of the same kind. For example, SMSPilot or MTS Marketolog sends SMS. The kinds of the core are listed in `AdzerCMS\Contracts\Module\CoreKind`. A feature module can add its own: `payments` has added the "payment service" kind, which is why T-Bank and YooKassa are separate modules

Dependencies:

- The Symfony packages stay on one LTS version, it is set in `extra.symfony.require`
- Add a JavaScript library to `importmap.php` of your package, `composer install` downloads it into `assets/vendor/`. List other files of the library, such as `.wasm`, in `importmap-files.php`: `['<import name>' => ['<path in the npm package>']]`. `asset('vendor/<npm package>/<path>')` gives the address of such a file on a page

All packages have one version. A `v<version>` tag on the `main` branch publishes each package in the `adzercms/<name>` repository and on Packagist. The repository of a new package is created by itself when the package gets into `main`. The next version is in `composer.json` of a package, in `extra.branch-alias`: `<major>.<minor>.x-dev`.

## Rules for the core and modules

The owner can turn off any module, and the site has to go on working. So:

- The core doesn't mention modules: neither their classes, nor fields, nor tables. It calls all modules that implement an interface from `contracts`
- For the core to find your class, implement the interface. Add the `#[AutoconfigureTag]` attribute to an interface that a module itself declares
- The names of the tables of a module start with the name of the module. They can refer to tables of the core, but tables of the core can't refer to them
- Values that only the module needs are in its classes, not in the configuration of the core
- Include a template of the theme through `@Theme`, of the admin panel through `@Admin`, of the account area through `@Cabinet`. The page then opens with any theme. Take the menu, the header, buttons and tables from there too, don't draw your own
- Pass a service of the core that itself calls modules to the constructor through a closure, otherwise Symfony reports a circular dependency

If an action can't be done, return an `AdzerCMS\Contracts\Refusal` object with the reason and the page where it can be fixed. For example, a customer pays an invoice, and the payment service isn't set up: the customer sees a text with a link. A plain string instead of `Refusal` gives no link.

## Rules for the code

Database:

- Write queries in DQL or with the DBAL query builder: they run on MySQL, MariaDB and PostgreSQL. Don't use words reserved in SQL, such as `order` and `group`, as names of tables, columns and aliases
- Check the length of a value in the form. If it doesn't fit into the column, the database returns an error
- Load the data for a list with one query per page. With a separate query for each row the page slows down when there are many rows
- Keep money in `DECIMAL` and calculate it with the `bcmath` functions: `float` loses cents in rounding
- Put a migration into the package that owns the table. Its version number must not repeat a number from another package. Write the values themselves in a migration instead of constants and classes of the engine: a class will change, but the migration has to work as before. The rest is in [Create the table](module-development/data.md#2-create-the-table) and [Change a table later](module-development/data.md#change-a-table-later)

Pages and texts:

- Write text for a user of the site into the translation files of the package, in English and Russian, in the ICU MessageFormat. Console messages and errors for developers are in English, without a translation
- Add a hidden `_token` field to a form that changes something: without it another site can send the form on behalf of your user. Don't put dots in field names, PHP replaces them with underscores
- Write JavaScript in files in `public/` of the package. The browser doesn't run code in attributes such as `onclick`. Find elements by `data-*` attributes
- The browser doesn't load scripts and fonts from other domains. If you can't do without another domain, as with a captcha, allow it in the module through `ContentSource`

Time, files and the console:

- Get the current time from Symfony Clock: `now()` or `DatePoint` in PHP, `now()` in a template. Make a pause with its `sleep()`. A test can then set any date
- Save files in the directory from the `adzercms.files_dir` parameter. Files can't be written next to the code on a server
- Save photos through `Photos`, and implement `PhotoRecord` in the entity with their names: the engine deletes a file after its name has left the record. Delete records with photos through Doctrine: if a cascade of the database deletes them, the files stay. `Photos::dataUri()` gives a photo for a PDF
- Send a file whose name changes together with its content through `ImmutableFileResponse`: the browser remembers it and doesn't load it again
- Pass passwords and keys to a command through stdin. Arguments are visible in the process list and stay in the console history
- Exit a scheduled job with the code `0` if it has done its work, even when another service has reported a problem. Write about the problem in the output. Another code means that the job itself has broken
- A service that remembers data for the time of a request has to implement `ResetInterface`. Otherwise the data of one visitor gets into the request of another

## Write a test

A test is in the package it checks. If a test looks for the price of a product on a page, it's a test of the shop, not of the core.

Ready classes for tests are in `packages/core/tests/`:

| Class | What it gives |
|---|---|
| `SchemaTestCase` | the base of a test with a database, `reread()` reads a record again after a request has changed it |
| `Browser` | signing in, sending forms, uploading files, reading lists and notifications on a page |
| `Container` | services, parameters, commands and translated texts |
| `Accounts` | accounts |
| `Configuration` | settings of the site |
| `Delivery` | sent emails and messages |
| `HttpAnswers` | HTTP answers of external services |
| `Queries` | `assertListingKeepsItsQueries()` checks that there are no more database queries when a list has more rows |

- If a test needs a kind module, such as a payment service, write a simple replacement and connect it in `packages/<name>/tests/services.php`, for tests of the core in `config/services_test.php`. Which modules are on in tests is written in [Tests](module-development.md#tests)
- A replacement of an external service answers the same way as the real one, errors included
- Don't check the markup of the theme in tests of the core and the shop: such a test fails with another theme
- Don't expect the first record to get the ID `1`: records are deleted after every test, but the numbering goes on
- If a test depends on the date, set it with the `mockTime()` function, in the time zone of PHP

## Check the pages in a browser

A script opens all pages of the admin panel and the account area on a narrow and a wide screen. It finds broken layout, errors of the server and of the browser console and repeated `id`s. It doesn't send forms that change anything. The script needs Node.js.

Start the site, and in another console window run the script with the email and the password of the administrator:

```sh
ADZERCMS_URL=http://127.0.0.1:8080 ADZERCMS_LOGIN=admin@example.com ADZERCMS_PASSWORD="$PASSWORD" tests/browser/run.sh
```

## If a test behaves strangely

- A replaced service doesn't work. Replace it once and before it is first used. Between two requests `KernelBrowser` creates the application again, and the replacement is lost: call `disableReboot()`
- A service used by a Doctrine listener can't be replaced. The listener is created at the first save to the database and remembers the real service, replace it earlier
- A record hasn't changed after a request. You got it before the request, read it once more: `reread()`
- There is no list on the page. It is loaded by a separate request, request it with the fragment header
- An email has been sent, but the counter shows zero. Only emails of the last request are counted, check them before you go to another page
- A selector with `:has()` finds nothing. Symfony CssSelector doesn't support it
- A PHPStan error disappears after clearing `tmpDir`. An old cache caused it

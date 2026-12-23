# Modules

English | [Русский](modules.ru.md)

A module is a Composer package of type `adzercms-module` with a Symfony bundle. Some modules add features to the site, others provide a replaceable part: the admin panel, the customer account area, the theme, sign-in with a service, SMS delivery, a messenger bot, captcha, an analytics counter, an ad platform.

## Enable a module

Require the package and add the module name to the environment variable of its kind, next to the names already there: in `.env` on a site under git, in `.env.local` otherwise.

```sh
composer require --no-install acme/shop acme/pigeon
```

```dotenv
MODULES=Shop
SMS_MODULES=Pigeon
```

The module name is the bundle class name without `Bundle`: for `ShopBundle` it's `Shop`.

| Variable | What it enables | How many |
|---|---|---|
| `MODULES` | site features | several |
| `ADMIN_MODULE` | admin panel | one |
| `CABINET_MODULE` | customer account area | one |
| `THEME_MODULE` | theme | one |
| `DESIGN_MODULE` | site design | one |
| `PDF_MODULE` | PDF documents | one |
| `LOGIN_MODULES` | sign-in with a service | several |
| `SMS_MODULES` | SMS delivery | several |
| `BOT_MODULES` | messenger bots | several |
| `CAPTCHA_MODULES` | captcha | several |
| `ANALYTICS_MODULES` | analytics counters | several |
| `ADS_MODULES` | ad platforms | several |

Separate several modules with commas. Feature modules can add their own kinds with their own variables.

Then commit the change. The hook of the commit installs the packages, builds the site with the modules and creates their tables; a site outside git runs `vendor/bin/adzercms-refresh` instead:

```sh
git commit -am 'Shop and SMS'
```

An installed module that isn't enabled adds nothing: no services, routes, commands or tables. If a module name is unknown, or a module it depends on isn't enabled, the build stops, lists the available names and leaves the site as it was.

Tests and static analysis don't read `.env.local`: a site that keeps the module lists there repeats them in `.env.test`.

## Enable a module from the admin panel

The Extensions section of the admin panel opens on all packages of the catalog, then a tab for each type the catalog has: modules, integrations, themes, site templates, mini-apps; themes go as cards. The type, the order and the demo link come from the extension catalog of adzercms.com; the `modules.store` setting on the Extensions page of the settings points the site to another catalog with the same format. A package the catalog doesn't list goes after the listed ones by name, typed by its kind: a theme as a theme, a module of another kind as an integration, a feature module as a module.

Each package has action buttons: install, update, remove, enable, disable. A button files an operation, and the `adzercms:modules` job applies one operation a minute. The operation keeps its outcome and the error output.

- Install, update and remove run Composer on a copy of the site: `rsync` copies the tree, `vendor` goes as hard links, so the operation leaves the processor and the memory of a small hosting plan to the visitors. The site gets the result only if Composer succeeds: the job builds the cache and assets in the copy while the site serves requests, then moves the copy into the site, migrates and switches under one hold. Updating an engine package updates all `adzercms/*` packages together, so every installed one offers the update as soon as any of them, the core included, has a new version
- Enabling or disabling checks the new module list the way the build does, builds it in a copy of the site without Composer, refreshes the site with it, and only then writes the variable: into `.env` on a site under git, into `.env.local` otherwise. On a site under git a variable set in `.env.local` refuses the operation: move it into `.env`
- On a site under git the job commits the change of a successful operation, and the hooks of the repository push it as for any commit. A site with uncommitted changes refuses operations and names the files; a commit made while an operation is being prepared refuses it too
- If a migration, the switch or the commit fails, the site gets its previous packages, files and module list back before it opens; applied migrations stay
- A version marked verified passed the automated module check of the engine; installing or updating to a version without the mark asks for confirmation
- Installing a module enables it in the same operation: after Composer the new module list is checked on the copy, and a refused list leaves the site untouched. Installing or enabling a module of a kind with one module replaces the enabled one after a confirmation naming it
- Removing an enabled module disables it in the same operation; if an enabled module depends on it, the operation refuses before Composer runs
- The enabled admin panel module has no disable button: enabling another admin panel module replaces it
- An installed theme that isn't enabled can be previewed. The operation builds the site with this theme next to the live one, without migrations and without touching `.env`; then the preview button opens the site in this theme to you alone, and the bar at the bottom of the page leads back. A site keeps one preview: a new one, a refresh or enabling the theme drops it. A theme with its own migrations has no preview

## Add your own module sources

The module sources on the Extensions page of the settings take a private Composer repository by its URL or a module uploaded as a ZIP archive. The catalog picks them up within a minute.

- A repository token goes into the credentials dialog of its row. With a login, Composer sends HTTP Basic, without one a Bearer token. The credentials belong to the host: all repositories of one host share them
- A ZIP archive needs `composer.json` at its root or in its only top-level folder, with the package name and a stable version. A new version of the package is a new archive
- A package from a ZIP wins over the repositories, and your repositories win over the base ones: the AdzerCMS collection on OPOTOPO, then Packagist
- The job writes your sources and the base repositories into the `repositories` of `composer.json` under names starting with `adzercms-` before each Composer run
- The row of the AdzerCMS collection connects your OPOTOPO account: Connect leads to sign-in and consent on OPOTOPO and back, Disconnect revokes the access of the site. While connected, the catalog and Composer reach the OPOTOPO host with the access of the connection instead of the credentials of its rows, so purchased modules install without a token; the job renews the access before Composer runs

## Turn on sign-in, SMS, a bot, captcha or a counter

Such a module works once it's switched on and its credentials are set. Settings are named `<kind>.<module>.<field>`:

```sh
bin/console adzercms:setting
bin/console adzercms:setting sms.pigeon.enabled 1
printf '%s' "$PIGEON_TOKEN" | bin/console adzercms:setting sms.pigeon.token --stdin
```

The first command lists all settings. Secrets are accepted only through stdin. Switching a module off keeps its credentials.

SMS and captcha use the first enabled module in list order. Sign-in services, bots and counters all work when enabled.

Users can disconnect a notification bot without setting a password. If the same service also provides their only sign-in method, they must add another sign-in method first.

An enabled counter brings a cookie notice bar to the bottom of the pages: the counter runs from the first page, the bar names the counter services, links the privacy policy from the `legal.privacy_url` setting and has a single accept button. A visitor opts out of cookies in the browser settings. Administrators and impersonated records get neither the bar nor the counters.

## Open the account in Telegram

The `telegram-app` module opens the customer account inside Telegram as a mini app of the site bot. Its settings are the bot ID, the digits of the bot token before the colon, and the switch:

```sh
bin/console adzercms:setting telegramapp.bot 1234567890
bin/console adzercms:setting telegramapp.enabled 1
```

Give the bot the address `https://<host>/telegram-app` in @BotFather: `/mybots`, the bot, Bot Settings, Configure Mini App. The settings page of the module shows the address in full.

A person whose Telegram is connected gets into the account at once. Another one creates an account, if the site offers registration, or signs in to an own account, and Telegram gets connected to it. The account takes the colors of the person's Telegram theme.

Use a bot of this site alone. Telegram signs the launch data for the bot, not for the address, so two sites with one bot accept the launch data of each other.

## Keep user balances

The `balance` module gives each user a balance: users top it up online and see the history of operations, an administrator credits, charges and corrects it. Online top-ups need the `payments` module and a payment provider: `tbank`, `yookassa` or `bank-transfer`, where an administrator confirms each transfer.

```sh
composer require --no-install adzercms/balance adzercms/yookassa
```

```dotenv
MODULES=Payments,Balance
PAYMENT_MODULE=YooKassa
```

- `balance.min_amount`, `balance.presets` and `balance.default_amount` — the minimum top-up, the preset amounts separated by commas and the amount the form offers
- Users who signed up earlier get their accounts when the database is updated. The account number, for example `u000123`, also works as a login
- A user with a balance or a debt can't delete their account. A user with operations is archived instead of being deleted
- Your own module charges a purchase with `AdzerCMS\Balance\Ledger::record()` and a movement kind it declares

## Invoice organizations

The `organizations` module keeps requisites of your organization and of the organizations of users, `invoices` issues invoices to them with acts and reconciliation acts as PDF files. The other modules are optional: `dadata` fills in requisites by INN and BIC, `sber` or `tbank-business` reads the bank statement and marks invoices as paid.

```sh
composer require --no-install adzercms/organizations adzercms/invoices adzercms/dompdf adzercms/dadata adzercms/tbank-business
```

```dotenv
MODULES=Organizations,Invoices
PDF_MODULE=Dompdf
DIRECTORY_MODULES=DaData
BANK_MODULE=TBankBusiness
```

- Add your own organization with its bank details, signature and stamp on the settings page of the Organizations module: without an active one the invoice and organization sections stay hidden
- `invoices.vat_percent`, `invoices.due_days` and `invoices.basis` — the VAT rate, the term of payment in days and the contract the documents refer to
- The settings pages of DaData and of the bank module list the steps to get their keys
- The [scheduler](installation.md#scheduler) reads the statement and cancels invoices past their term. An inflow that matches no single invoice waits for an administrator in the invoices section

## Sell on OPOTOPO

The `opotopo` module turns the catalogs of other modules into seller listings on the [OPOTOPO](https://opotopo.com) marketplace through its Seller API: new items become listings, changed ones are updated, and the listings of items gone from a catalog are archived. A module offers its catalog only when `opotopo` is installed.

```sh
printf '%s' "$OPOTOPO_KEY" | bin/console adzercms:setting opotopo.key --stdin
bin/console adzercms:setting opotopo.organization "$OPOTOPO_ORGANIZATION_ID"
bin/console adzercms:setting opotopo.publish 1
```

- `opotopo.key` — a key from the "For developers" section of your OPOTOPO account; the permissions it needs are listed in the [PHP client guide](https://opotopo.com/en/knowledge/developers/klient-na-php) and in the steps on the module's settings page
- `opotopo.organization` — the seller organization; without it the listings go to the organization of the key, or to its owner for a personal key
- `opotopo.publish` — sends the listings to publication after every change; switched off, new listings stay drafts

The [scheduler](installation.md#scheduler) runs the export. Items the marketplace refuses are listed in the job output with the reason and, with the `support` module, in the operators' daily digest until they go through.

## A module for one site

Put it into the `modules/` directory: the project template adds `modules/*` as a path repository, so `composer require` finds the module by its package name.

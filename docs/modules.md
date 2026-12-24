# Modules

English | [Русский](modules.ru.md)

A module adds a feature to the site, such as a shop, payments or mailings, or replaces a part of it: the admin panel, the customer account area, the theme, SMS delivery. It's a Composer package of type `adzercms-module` with a Symfony bundle.

## Enable a module

1. Add the packages to `composer.json` without installing them yet:

   ```sh
   composer require --no-install acme/shop acme/pigeon
   ```

2. Add the module names to the environment variables. A site under git keeps them in `.env`, any other site in `.env.local`:

   ```dotenv
   MODULES=Shop
   SMS_MODULES=Pigeon
   ```

   The module name is its bundle class without `Bundle`: `ShopBundle` is `Shop`. Separate several names with commas.

3. Commit the change. The hook installs the packages, builds the site and creates the tables of the modules:

   ```sh
   git commit -am 'Shop and SMS'
   ```

   Without git, run `vendor/bin/adzercms-refresh` instead of the commit.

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

Some modules add variables of their own: `payments` brings `PAYMENT_MODULE`, `realtime` brings `HUB_MODULE`.

A package that is installed but not listed in a variable doesn't affect the site. If a name is misspelled, or a module yours can't work without isn't enabled, the build stops and shows the available names, and the site keeps working as before.

Tests and static analysis don't read `.env.local`. If your modules are listed there, repeat the list in `.env.test`.

## Enable a module from the admin panel

The Extensions section shows the catalog of adzercms.com: modules, integrations, themes, site templates and mini-apps. Buttons install, update, remove, enable and disable any of them.

A button puts an operation in the queue, and the [scheduler](installation.md#scheduler) carries out one operation a minute. The same section shows how the operation ended and what the error was.

- Composer works on a copy of the site, so an installation doesn't get in the way of visitors. The site closes only for a short while, to move the new files and run migrations
- If an operation fails, the site gets its previous packages and module list back. Migrations that have already run are not rolled back
- All `adzercms/*` packages are updated together
- An installed module is enabled at once, a removed one is disabled. A module that another enabled one can't work without can't be removed
- A site has one admin panel, one account area and one theme. A new module replaces the previous one, and you confirm the replacement first
- The verified mark is on versions that passed the automated module check. Installing a version without the mark has to be confirmed
- You can preview an installed theme before enabling it. Only you see the site in it, and the bar at the bottom of the page takes you back. The preview is gone once the site is updated, the theme is enabled or another theme is previewed. A theme with its own migrations can't be previewed

If the site is under git:

- A successful operation ends with a commit
- Operations don't start while there are uncommitted changes, the admin panel names the files. A commit made during an operation cancels it
- The module lists have to be in `.env`. If a list is set in `.env.local`, move it, or the operation is refused

A site can also take extensions from another catalog of the same format: `modules.store` on the Extensions page of the settings holds its address. Installed packages the catalog doesn't have are at the end of the list.

## Add your own module sources

On the Extensions page of the settings you can add a private Composer repository or upload a module as a ZIP archive. They appear in the catalog within a minute.

- A repository token is entered in its row. With a login Composer sends HTTP Basic, without one a Bearer token. The token works for all repositories of the same host
- In the archive, `composer.json` has to be at the root or in the only folder, with the package name and a stable version. To update the module, upload a new archive
- If several sources have the package, it's taken from the ZIP, then from your repositories, then from the AdzerCMS collection on OPOTOPO and from Packagist
- Modules bought on OPOTOPO install without a token. Press Connect in the row of the AdzerCMS collection and sign in to your OPOTOPO account; Disconnect revokes the access
- The site writes the sources to `repositories` of `composer.json` by itself, under names starting with `adzercms-`. Change them in the admin panel: the site overwrites edits made in the file

## Turn on sign-in, SMS, a bot, captcha or a counter

Once enabled, such a module needs the keys of its service. Enter them in the settings of the admin panel or in the console, where a setting is named by the kind, the module and the field:

```sh
bin/console adzercms:setting
bin/console adzercms:setting sms.pigeon.enabled 1
printf '%s' "$PIGEON_TOKEN" | bin/console adzercms:setting sms.pigeon.token --stdin
```

The first command lists all settings. Secrets are accepted only through stdin.

- The first enabled module in the list sends SMS, and the first one shows captcha. Sign-in services, bots and counters all work
- A module that is switched off keeps its keys
- Users disconnect a notification bot without a password. If they sign in only with that service, they have to add another sign-in method first
- A counter comes with a cookie notice at the bottom of the pages and its accept button. The counter runs from the first page and doesn't wait for the button. The link to the privacy policy comes from the `legal.privacy_url` setting. Administrators, also when signed in as a customer, see neither the notice nor the counters

## Open the account in Telegram

The `telegram-app` module opens the customer account inside Telegram, in the mini app of your bot.

1. Set the bot ID and switch the module on. The ID is the digits of the bot token before the colon:

   ```sh
   bin/console adzercms:setting telegramapp.bot 1234567890
   bin/console adzercms:setting telegramapp.enabled 1
   ```

2. In @BotFather open `/mybots`, choose the bot, then Bot Settings and Configure Mini App. Paste the address `https://<host>/telegram-app`, the settings page of the module shows it in full.

Customers whose Telegram is already connected get into the account at once. Others sign in to their account, or sign up if registration is open, and Telegram gets connected to it. The account takes its colors from the Telegram theme.

Don't connect one bot to two sites. Telegram signs the sign-in data for the bot, not for the address, so one site accepts a sign-in issued for the other.

## Keep user balances

With the `balance` module every user has a balance. Users top it up online and see the history of operations, an administrator can credit, charge or correct the amount.

Top-ups need the `payments` module and a payment provider: `tbank`, `yookassa` or `bank-transfer`. With the last one the customer transfers the money, and an administrator confirms each transfer.

```sh
composer require --no-install adzercms/balance adzercms/yookassa
```

```dotenv
MODULES=Payments,Balance
PAYMENT_MODULE=YooKassa
```

- `balance.min_amount` is the smallest top-up, `balance.presets` the ready amounts separated by commas, `balance.default_amount` the amount already in the form
- Users who signed up earlier get a balance when the database is updated. The account number, for example `u000123`, also works as a login
- Users with money left or a debt can't delete their account. An account that has had operations is archived by an administrator
- To charge money from your own module, declare a kind of operation and call `AdzerCMS\Balance\Ledger::record()`

## Invoice organizations

The `organizations` module keeps the details of your organization and of your customers' organizations. The `invoices` module issues invoices and acts to them as PDF files, reconciliation acts included.

The rest is optional: `dadata` fills in the details by INN and BIC, `sber` or `tbank-business` reads the bank statement and marks invoices as paid.

```sh
composer require --no-install adzercms/organizations adzercms/invoices adzercms/dompdf adzercms/dadata adzercms/tbank-business
```

```dotenv
MODULES=Organizations,Invoices
PDF_MODULE=Dompdf
DIRECTORY_MODULES=DaData
BANK_MODULE=TBankBusiness
```

- Start with your own organization: on the settings page of the Organizations module fill in the bank details and upload the signature and the stamp. Without it the invoice and organization sections are hidden
- `invoices.vat_percent` is the VAT rate, `invoices.due_days` the term of payment in days, `invoices.basis` the contract the documents refer to
- The settings pages of DaData and of the bank module explain step by step how to get the keys
- The [scheduler](installation.md#scheduler) reads the statement and cancels overdue invoices. If it isn't clear which invoice was paid, the payment waits for an administrator in the invoices section

## Sell on OPOTOPO

The `opotopo` module publishes the products of the site as listings on the [OPOTOPO](https://opotopo.com) marketplace. A new product becomes a listing, changes are carried over to it, and once the product is gone from the site, the listing is archived.

```sh
printf '%s' "$OPOTOPO_KEY" | bin/console adzercms:setting opotopo.key --stdin
bin/console adzercms:setting opotopo.organization "$OPOTOPO_ORGANIZATION_ID"
bin/console adzercms:setting opotopo.publish 1
```

- `opotopo.key` is a key from the "For developers" section of your OPOTOPO account. The permissions it needs are listed on the settings page of the module and in the [PHP client guide](https://opotopo.com/en/knowledge/developers/klient-na-php)
- `opotopo.organization` is the organization you sell from. Without it the listings go to the organization of the key, or to its owner for a personal key
- `opotopo.publish` publishes the listings after every change. Switched off, new listings stay drafts

The [scheduler](installation.md#scheduler) exports the products once an hour. If the marketplace refuses a product, the reason is in the job output and, with the `support` module, also in the operators' daily digest.

## A module for one site

Put a module only your site needs into the `modules/` directory. `composer require` finds it there by the package name, no separate repository is needed. [Writing a module](module-development.md) tells how to write one.

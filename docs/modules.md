# Modules

English | [Русский](modules.ru.md)

How to install and set up the modules of an AdzerCMS site: a shop, payments, mailings, sign-in with social networks, a theme and others. You don't have to be a programmer or have any other special skills, access to the admin area of the site is enough. A site that is run from the console has [a section of its own](#install-a-module-from-the-console).

Some modules have their own guides. Once a module is installed, its guide opens in the admin area too: press "Guide" in the row of the module in "Extensions".

- [Building a site](../packages/pages/docs/guide.md)
- [Working with the pages of the site](../packages/pages/docs/manage.md)
- [A site builder for your clients](../packages/builder-projects/docs/guide.md)
- [Starting an online shop](../packages/shop/docs/guide.md)
- [Running the shop](../packages/shop/docs/manage.md)
- [Taking payments on the site](../packages/payments/docs/guide.md)
- [Working with payments and balances](../packages/payments/docs/manage.md)
- [Invoices and acts for companies](../packages/invoices/docs/guide.md)
- [Working with invoices](../packages/invoices/docs/manage.md)
- [Posting products in Telegram, MAX and VK](../packages/posts/docs/guide.md)
- [Taking requests from your site](../packages/leads/docs/guide.md)
- [Working with leads](../packages/leads/docs/manage.md)
- [Starting customer support](../packages/support/docs/guide.md)
- [Answering clients](../packages/support/docs/manage.md)
- [Notices of the site: email, Telegram, MAX, SMS](../packages/mailing/docs/guide.md)
- [Mailings to clients](../packages/mailing/docs/manage.md)
- [Pages that update without reloading](../packages/realtime/docs/guide.md)
- [Mobile app of the site](../packages/mobile/docs/guide.md)
- [The account area in Telegram](../packages/telegram-app/docs/guide.md)
- [Selling products on OPOTOPO](../packages/opotopo/docs/guide.md)
- [Running sales on OPOTOPO](../packages/opotopo/docs/manage.md)

## Install a module

1. Open "Extensions" in the admin area and find the module by its name.
2. Press "Install". If the site asks whether to go on with a version that isn't verified, press "Yes". The "verified" mark is on versions that passed the automated check.

   ![The Extensions section with the Online shop module, the Install button is outlined](../packages/shop/docs/images/en/install.png)

The installation starts within a minute, the "Operations" tab shows its progress. The module turns on by itself. At the end of the installation the site closes for a short while, and visitors see error 503.

If the installation fails, the site keeps working without the module, and the "Operations" tab shows the reason.

## Update, disable or remove a module

The buttons are in the row of the module in "Extensions", an action starts within a minute:

- "Update" appears when there is a new version. All AdzerCMS packages are updated together
- "Disable": the module stops working, its settings and keys stay. "Enable" brings the module back together with the modules it can't work without
- "Remove": the site removes the package of the module

You can't disable or remove a module that another enabled module needs.

## Change the theme

A site has one theme. When you install or enable another one, the site asks you to confirm the replacement. The admin area, the account area and the design of the site are replaced the same way.

You can look at a theme that is installed but disabled before anyone else sees it:

1. Press "Prepare preview" in its row. Within a minute the button changes to "Preview".
2. Press "Preview". Only you see the site in the new theme.
3. To finish, press "Exit preview" at the bottom of the page.

The preview also ends if you update the site, enable this theme or preview another one. A theme that changes the tables of the database has no preview.

## Enter the keys of a service

Modules of payments, SMS, sign-in, bots, captcha and counters need the keys of their services.

1. Open "Settings" and choose the module in the "Integrations" group.
2. Get the keys by the steps under "Getting access".
3. Turn on "Active", paste the keys and press "Save". If the page has "Credentials" in place of the fields for the keys, enter the keys with the "Change" button.

- If two SMS modules are on, messages are sent by the one that was installed first. Captcha is chosen the same way. Sign-in services, bots and counters all work at the same time
- Together with a counter, a cookie notice with an "Accept" button appears at the bottom of the pages. The counter starts counting at once, it doesn't wait for the button. Set the address of the policy for the notice in "Settings" → "General" → "Documents" → "Privacy policy link"
- Counters don't count visits of an administrator, and an administrator doesn't see the notice, even when signed in as a customer

## Add a source of modules

Modules come from the catalog of adzercms.com. Add other sources in "Settings" → "Extensions" → "Module sources", their modules appear in "Extensions" within a minute:

- A private Composer repository. Press "Connect repository" and type its address. If the repository needs a token or a login, enter them with the "Credentials" button in its row. They work for all repositories on the same domain
- A module in a ZIP archive. Press "Upload ZIP". The archive has to contain `composer.json` with the package name and a stable version, at the root or in the only folder. To update the module, upload a new archive
- Modules bought on OPOTOPO. Press "Connect" in the row of the AdzerCMS collection and sign in to your OPOTOPO account. "Disconnect" closes your purchases to the site

If several sources have the same package, the site takes it from a ZIP archive first, then from your repository, then from the collection on OPOTOPO, then from Packagist.

In place of the catalog of adzercms.com you can name your own one of the same format, the field is "Extension catalog address" on the same page.

## If an installation doesn't start

- The operation keeps waiting. The [scheduler](maintenance.md#scheduler) doesn't work on the server, pass this link to the person who set up the site
- The site shows a list of files with uncommitted changes. The site is under git, and somebody has changed its files on the server. These changes have to be committed or undone
- The site asks you to move the list of modules. Under git the lists have to be in `.env`, not in `.env.local`

## Install a module from the console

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

Some modules add variables of their own: `payments` brings `PAYMENT_MODULE`, `realtime` brings `HUB_MODULE`, `posts` brings `POST_MODULES`.

If a package is installed but the module name isn't in any variable, the module doesn't work. If you've made a mistake in a name or haven't enabled another module that yours needs, the build stops and shows the error, and the site keeps working as before.

Tests and static analysis don't read `.env.local`. If your modules are listed there, repeat the list in `.env.test`.

If the site is under git and modules are installed from the admin area too:

- The site makes a commit by itself after every operation. If another commit appears during an operation, the site cancels the operation
- If an operation fails, the previous packages and modules come back, but the tables that migrations have already changed stay changed
- The site writes the sources added in the admin area to the `repositories` section of `composer.json` with names that start with `adzercms-`. Change them only in the admin area: the site overwrites changes made in the file

You can also set the keys of a service and other settings of a module from the console. A setting is named by the kind of the module, its name and the field:

```sh
bin/console adzercms:setting
bin/console adzercms:setting sms.pigeon.enabled 1
printf '%s' "$PIGEON_TOKEN" | bin/console adzercms:setting sms.pigeon.token --stdin
```

The first command lists all settings. Secrets are accepted only through stdin. Of the SMS and captcha modules, the one that comes first in its list works.

## A module for one site

Put a module only your site needs into the `modules/` directory. `composer require` finds it there by the package name, no separate repository is needed. [Writing a module](module-development.md) tells how to write one.

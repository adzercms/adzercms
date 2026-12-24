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

Some modules add variables of their own: `payments` brings `PAYMENT_MODULE`, `realtime` brings `HUB_MODULE`, `posts` brings `POST_MODULES`.

If a package is installed but the module name isn't in any variable, the module doesn't work. If you've made a mistake in a name or haven't enabled another module that yours needs, the build stops and shows the error, and the site keeps working as before.

Tests and static analysis don't read `.env.local`. If your modules are listed there, repeat the list in `.env.test`.

## Enable a module from the admin panel

The Extensions section shows the catalog of adzercms.com: modules, integrations, themes, site templates and mini-apps. Buttons install, update, remove, enable and disable any of them.

A button puts an operation in the queue, and the [scheduler](installation.md#scheduler) carries out one operation a minute. The same section shows how the operation ended and what the error was.

- While a module is being installed, the site works. Visitors see error 503 only at the end, when the site closes for a short while to move files and change database tables
- If an operation fails, the site goes back to the previous packages and modules. The tables that migrations have already changed stay changed
- All `adzercms/*` packages are updated together
- After installation a module is enabled at once. You can't remove a module that another enabled module needs
- Only one admin panel, one account area and one theme work on a site. When you install a new theme, for example, the site asks you to confirm that the theme replaces the previous one
- The verified mark is on versions that passed the automated check. If there is no mark, the site asks you to confirm the installation
- You can preview an installed theme before enabling it: only you see the site in the new theme. Press Preview in the row of the theme, and if there is no such button yet, press Prepare preview first. To end the preview, press Exit preview on the bar at the bottom of the page. The preview also ends if you update the site, enable this theme or preview another one. If a theme changes database tables, you can't preview it

If the site is under git:

- After a successful operation the site makes a commit by itself
- If there are uncommitted changes in the site directory, an operation doesn't start, and the admin panel shows the list of these files. If you make a commit during an operation, the site cancels the operation
- The module lists have to be in `.env`. If a list is set in `.env.local`, move the list to `.env`, otherwise you can't install a module

You can replace the catalog of adzercms.com with your own one of the same format. Set the address of the catalog in the `modules.store` field on the Extensions page of the settings. Installed packages that aren't in the catalog are shown at the end of the list.

## Add your own module sources

On the Extensions page of the settings you can add a private Composer repository or upload a module as a ZIP archive. They appear in the catalog within a minute.

- If a repository needs a token, enter the token in the row of this repository. If the repository also needs a login, enter the login there too: Composer sends them as HTTP Basic, and a token without a login as Bearer. The token works for all repositories on the same domain
- A ZIP archive has to contain a `composer.json` file with the package name and a stable version. The file can be at the root of the archive or in a folder, if this folder is the only one in the archive. To update the module, upload a new archive
- Several sources may have the same package. The site looks for it among the ZIP archives first, then in your repositories, then in the AdzerCMS collection on OPOTOPO and on Packagist
- Modules bought on OPOTOPO install without a token. Press Connect in the row of the AdzerCMS collection and sign in to your OPOTOPO account. The Disconnect button closes your purchases to the site
- The site writes the sources added in the admin panel to the `repositories` section of `composer.json`, their names start with `adzercms-`. Change these sources only in the admin panel: the site overwrites changes made in the file

## Turn on sign-in, SMS, a bot, captcha or a counter

Once enabled, such a module needs the keys of its service. Enter them in the settings of the admin panel or in the console, where a setting is named by the kind, the module and the field:

```sh
bin/console adzercms:setting
bin/console adzercms:setting sms.pigeon.enabled 1
printf '%s' "$PIGEON_TOKEN" | bin/console adzercms:setting sms.pigeon.token --stdin
```

The first command lists all settings. Secrets are accepted only through stdin.

- If two SMS modules are enabled, messages are sent by the one that comes first in `SMS_MODULES`. Captcha is chosen the same way. Sign-in services, bots and counters all work at the same time
- When you switch a module off, the keys you entered are kept
- A user can turn off notifications from a bot at any time, no password is needed. But if the user signs in to the site only with this messenger, they have to add another sign-in method first
- Together with a counter, a cookie notice with an accept button appears at the bottom of the pages. The counter starts working at once, before the button is pressed. Set the address of the privacy policy for the notice in the `legal.privacy_url` setting. Counters don't count visits of an administrator, and an administrator doesn't see the notice either, even when signed in as a customer

## Open the account in Telegram

The `telegram-app` module opens the customer account inside Telegram, in the mini app of your bot.

1. Set the bot ID and switch the module on. The ID is the digits of the bot token before the colon:

   ```sh
   bin/console adzercms:setting telegramapp.bot 1234567890
   bin/console adzercms:setting telegramapp.enabled 1
   ```

2. In @BotFather open `/mybots`, choose the bot, then Bot Settings and Configure Mini App. Paste the address `https://<site domain>/telegram-app`, you can copy it on the settings page of the module.

If a customer has already connected Telegram to their account, the account area opens at once. If not, the customer signs in or signs up once, and after that the account area opens at once too. The colors of the account area match the theme the customer has chosen in Telegram.

Don't connect one bot to two sites. Telegram confirms a sign-in for the bot, not for the site, so the owner of one site could sign in to the accounts of their customers on the other.

## Keep user balances

With the `balance` module every user has a balance. Users top it up online and see the history of operations, an administrator can credit, charge or correct the amount.

Top-ups need the `payments` module and one of the payment modules: `tbank`, `yookassa` or `bank-transfer`. With the first two the customer pays right on the site. With `bank-transfer` the customer transfers the money to your account, and an administrator confirms each transfer in the admin panel.

```sh
composer require --no-install adzercms/balance adzercms/yookassa
```

```dotenv
MODULES=Payments,Balance
PAYMENT_MODULE=YooKassa
```

- `balance.min_amount` is the smallest top-up, `balance.presets` the ready amounts separated by commas, `balance.default_amount` the amount already in the form
- Users who signed up before the module was installed have a balance too
- Every balance has an account number, for example `u000123`. A user can sign in to the site with this number instead of an email
- While there is money or a debt on the balance, the user can't delete their account. An administrator doesn't delete an account that has had operations but archives it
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

- Start with your own organization: on the settings page of the Organizations module fill in the bank details and upload the signature and the stamp. Until you fill in the details, the invoice and organization sections are hidden
- `invoices.vat_percent` is the VAT rate, `invoices.due_days` the term of payment in days, `invoices.basis` the contract the documents refer to
- The settings pages of DaData and of the bank module explain step by step how to get the keys
- Every 10 minutes the [scheduler](installation.md#scheduler) reads the bank statement and marks the paid invoices, and once a day it cancels the overdue ones. If a payment doesn't make it clear which invoice was paid, an administrator chooses the invoice in the invoices section

## Sell on OPOTOPO

The `opotopo` module puts the goods of the site on the [OPOTOPO](https://opotopo.com/en) marketplace as listings: the products of the `shop` module, the modules and themes of the `extensions` catalog and the goods of [modules you've written yourself](module-development/opotopo.md). Buyers order and pay on OPOTOPO. The orders for products of the shop also appear [on your site](#orders-of-the-shop), the other orders stay in your OPOTOPO account.

The module creates a listing for every new item. If you change the item on the site, the listing changes too. If you delete the item or turn off its module, the listing goes to the archive.

```sh
printf '%s' "$OPOTOPO_KEY" | bin/console adzercms:setting opotopo.key --stdin
bin/console adzercms:setting opotopo.organization "$OPOTOPO_ORGANIZATION_ID"
bin/console adzercms:setting opotopo.publish 1
```

- `opotopo.key` is a key from the ["API and MCP"](https://opotopo.com/en/profile/developers) section of your OPOTOPO account with the "Edit listings" permission. If the site has a shop, also tick "Orders and sales" and "Event webhooks"
- `opotopo.organization` is the organization you sell on behalf of. If you don't set one, the seller is the organization that owns the key, or the owner of a personal key
- `opotopo.publish` publishes the listings at once. While this setting is off, new listings stay drafts. If you turn it on later, the site publishes the drafts too

OPOTOPO publishes goods only with a photo and an address. Add the address to your OPOTOPO account on the ["Addresses" tab](https://opotopo.com/en/profile/settings?tab=addresses).

When you edit a product of the shop, start a sale or sell the last piece, the listing changes within a minute. Other changes, such as a new name of a category or an item of the extension catalog, go to the marketplace once an hour. The [scheduler](installation.md#scheduler) does both. If you change the key or the organization, the site sends all items again. If OPOTOPO doesn't accept an item, the item and the reason stand in "Settings" → "OPOTOPO", in the "Refused by OPOTOPO" table, and with the `support` module also in the daily to-do list of the operators.

### Products of the shop

You don't need to mark products for OPOTOPO: the site sends every active product that can be bought.

At first OPOTOPO doesn't know the categories of your shop and refuses the products: `"category":"SHOP_CATEGORY_UNMAPPED:Kitchen > Cups"`. In your OPOTOPO account open the ["Sources" tab](https://opotopo.com/en/profile/ads?tab=feeds) and choose an OPOTOPO category for each category of yours. The next hour the site sends the products again. You do this once for each category.

What gets into the listing:

- The price is the same as on the site, with the sale discount
- Of the photos, the first 10. If the site puts a watermark on photos, OPOTOPO gets them without it: the marketplace doesn't publish photos with somebody else's watermark
- Each variant gets a listing of its own. A T-shirt in the sizes S and M becomes two: "T-shirt, S" and "T-shirt, M". The variants of a digital product stay in one listing
- The quantity from the `stock` module. When the product is sold out, the listing stays and shows that the product is out of stock. If you don't track the stock of a product, the site sends the quantity 9999
- The brand, the barcode, and the weight and dimensions of the package, if you [have filled them in](../packages/shop/docs/manage.md#sell-on-opotopo)
- The files of a digital product and the characteristics, if the shop has modules for them. OPOTOPO gives the files to the buyer after payment. It finds a characteristic by its name and skips the ones the category doesn't have

### Orders of the shop

When a buyer pays for your product on OPOTOPO, the order appears in the "Orders" section of the admin panel, and the administrators get a message about it. In the "Payment" column such an order has "OPOTOPO". The site starts to get orders within an hour after you save the key. If the orders can't come, the settings page of the module tells why.

- The `stock` module takes the sold pieces off, as with an order placed on the site. Say one cup is left, and two people buy it at the same time, one on the site and one on OPOTOPO. Both have paid, so both orders stay, and the quantity in the product card becomes −1: you're one cup short
- The status changes after the one on OPOTOPO, so the page of such an order has no list of statuses. It has buttons instead:
  - "Hand over for delivery" — if you deliver the goods yourself, enter the tracking number. If the buyer has chosen a carrier, pick the point you will take the parcel to or call a courier. OPOTOPO takes the weight and the dimensions from the listings, enter your own if the parcel is packed another way. After that the order page gets "Label" and "Waybill" to print
  - "Ready for pickup" — if the buyer collects the goods. OPOTOPO sends the buyer a code
  - "Hand over by code" — enter the code the buyer tells you. Give the goods only after the code is accepted: that is when the bank charges the payment
  - "Cancel the order" — write the reason, and OPOTOPO returns the money to the buyer
- When a buyer returns the goods, the pieces go back to the stock. If the buyer has returned everything, the order becomes cancelled
- OPOTOPO takes the money, returns it, issues the receipt and writes to the buyer. The site does none of this for such an order

If the site was down when somebody bought your product, the order appears within an hour after the site is up again.

## A module for one site

Put a module only your site needs into the `modules/` directory. `composer require` finds it there by the package name, no separate repository is needed. [Writing a module](module-development.md) tells how to write one.

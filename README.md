# AdzerCMS

[![CI](https://github.com/adzercms/adzercms/actions/workflows/ci.yml/badge.svg)](https://github.com/adzercms/adzercms/actions/workflows/ci.yml)

English | [Русский](README.ru.md)

AdzerCMS is a free CMS on PHP and Symfony. Use it to make a company website, an online shop or an account area where customers see their orders, invoices and balance and write to support.

A site is put together from modules. A company that needs pages and request forms can do with `pages` and `leads`, a shop will need `shop` and a payment module. Each module is a Composer package. If there isn't one that fits, you can [write your own](docs/module-development.md).

Version 1.0 isn't out yet. Until it is, you may have to fix the modules you wrote yourself after updating the CMS.

Sample sites and the catalog of modules and themes are on [adzercms.com](https://adzercms.com).

## New site

```sh
composer create-project adzercms/skeleton my-site --stability=dev
```

You get a project with an admin panel, a customer account area and the default theme. Next, connect a database, create an administrator and set up the web server: [installation step by step](docs/installation.md).

## Requirements

- Linux with `git` and `rsync`
- PHP 8.4 or 8.5 with `bcmath`, `intl`, `mbstring`, `sodium`, `xmlwriter` and `zip`, on the command line also `pcntl` and `posix`
- Composer 2
- PostgreSQL with the `pdo_pgsql` PHP extension, or MySQL or MariaDB with `pdo_mysql`

Needed by some modules:

- the `imagick` extension — for `pages`, `shop` and `organizations`. Composer won't install them without it. A site without these modules works without `imagick` too, but users can't upload profile photos there
- the `gd` extension — for `dompdf`

Optional:

- Valkey or Redis to keep sessions
- the [GeoLite2-City](https://dev.maxmind.com/geoip/geolite2-free-geolocation-data) database to show the city an account was signed in from

## What every site has

Customers sign in with email or phone and recover a forgotten password themselves. An administrator creates the accounts or lets visitors sign up themselves. In the account customers see the devices they are signed in on and can sign out on any of them.

Administrators manage users, change settings and site texts, install and update modules. They can sign in as a customer and see that customer's account.

The site sends notifications and keeps a log of them, and sends nothing during quiet hours. It creates the sitemap, meta tags and structured data for search engines by itself. The interface is in English and Russian.

You can use your own admin panel, account area and theme instead of the default ones.

## Modules

| What it adds | Packages |
|---|---|
| Pages put together from blocks and a visual editor for them | `pages`, `builder` |
| A request form on any page. In the admin panel a request has a stage, a manager and a deadline; with a payment module the client pays for it by a link | `leads` |
| Online shop: products with photos and variants, a cart, delivery and pickup | `shop` |
| Product stock: nobody can order more than there is | `stock` |
| Payment on the site through T-Bank and YooKassa or by bank transfer | `payments`, `tbank`, `yookassa`, `bank-transfer` |
| A balance customers top up online and its operation history | `balance` |
| Invoices and acts for companies. Company details are found by INN, payments are marked from the bank statement | `organizations`, `invoices`, `dadata`, `sber`, `tbank-business` |
| Sign-in with VK ID, Yandex ID, Sber ID and Telegram | `vk-id`, `yandex-id`, `sber-id`, `telegram` |
| Customer account in a Telegram mini app | `telegram-app` |
| Support requests with files and a knowledge base | `support` |
| Mailing to chosen users by email, SMS and bots | `mailing` |
| Users invite friends by a link of their own, and a shop module or your own one rewards them for it | `referrals` |
| Notifications from a bot in Telegram and MAX | `telegram-bot`, `max-bot` |
| Posts about new records of the site in your Telegram and MAX channels and in your VK community | `posts`, `telegram-channel`, `max-channel`, `vk-community` |
| Sending SMS through SMSPilot and MTS Marketolog | `sms-pilot`, `mts-marketolog` |
| Yandex SmartCaptcha, Cloudflare Turnstile or hCaptcha | `smart-captcha`, `turnstile`, `hcaptcha` |
| Yandex Metrica and Google Analytics counters | `yandex-metrika`, `google-analytics` |
| Data on an open page updates without reloading | `realtime`, `centrifugo` |
| API for a mobile app and push notifications | `mobile`, `expo` |
| PDF documents | `dompdf` |
| A builder where users make sites of their own | `builder-projects` |
| A catalog of modules and themes like the one on adzercms.com | `extensions` |
| Listings on OPOTOPO for the products of the shop, the goods of your own modules and the catalog of modules | `opotopo` |

The package `adzercms/<name>` is in the directory `packages/<name>`. Besides the modules of the table, there are:

- `core` and `contracts` — the core and the interfaces for modules
- `admin`, `cabinet`, `theme` — the default admin panel, customer account area and theme
- `skeleton` and `module-skeleton` — templates of a new site and a new module
- `morphology`, `morphology-ru` and `morphology-en` — word forms: pymorphy3 rewritten in PHP, the OpenCorpora dictionary for Russian and the SPECIALIST Lexicon for English

## Documentation

- [Installing a site](docs/installation.md)
- [Maintaining a site: updates, backups, the scheduler](docs/maintenance.md)
- [Modules: enabling and settings](docs/modules.md)
- [Building a site: pages, the menu, documents](packages/pages/docs/guide.md)
- [Giving clients a site builder](packages/builder-projects/docs/guide.md)
- [Running an online shop](packages/shop/docs/guide.md)
- [Taking payments on the site](packages/payments/docs/guide.md)
- [Issuing invoices and acts to companies](packages/invoices/docs/guide.md)
- [Publishing posts in your channels](packages/posts/docs/guide.md)
- [Taking requests from your site](packages/leads/docs/guide.md)
- [Starting customer support](packages/support/docs/guide.md)
- [Setting up notices and writing to clients](packages/mailing/docs/guide.md)
- [Writing your own module](docs/module-development.md)
- [Extending the shop](packages/shop/docs/extending.md)
- [Posts from your module and channels of your own](packages/posts/docs/extending.md)
- [Publishing an extension in the catalog](packages/extensions/docs/publishing.md)
- [Engine development](docs/engine-development.md)

## Contributing

Found a bug? Open an [issue](https://github.com/adzercms/adzercms/issues). Send pull requests here too: the repositories of single packages are read-only copies. Read [CONTRIBUTING.md](CONTRIBUTING.md) and [CODE_OF_CONDUCT.md](CODE_OF_CONDUCT.md) first.

Don't write about vulnerabilities in issues, there is a private form for them: [SECURITY.md](SECURITY.md).

Changes are listed in [CHANGELOG.md](CHANGELOG.md).

## License

[MIT](LICENSE). The [license](packages/morphology/LICENSE) of `morphology` includes the notices of pymorphy3 and DAWG-Python, the `morphology-ru` dictionary is under [CC BY-SA 3.0](packages/morphology-ru/LICENSE), the `morphology-en` dictionary is under [CC BY-SA 4.0 and the terms of the SPECIALIST NLP Tools](packages/morphology-en/LICENSE).

# AdzerCMS

[![CI](https://github.com/adzercms/adzercms/actions/workflows/ci.yml/badge.svg)](https://github.com/adzercms/adzercms/actions/workflows/ci.yml)

English | [Русский](README.ru.md)

A PHP and Symfony engine for websites, online shops and customer accounts. Free, under the MIT license.

An AdzerCMS site is a Symfony application put together from Composer packages. The core holds users, sign-in, settings and notifications; pages, the shop, payments and the rest are installed as separate packages. If you don't need the shop, don't install its package, and the project will have neither its code nor its tables.

There is no version 1.0 yet. Until then the interfaces for modules may change, and you may have to fix your own module after an update.

You can open sites built with the engine on [adzercms.com](https://adzercms.com), the extension catalog is there too.

## New site

```sh
composer create-project adzercms/skeleton my-site --stability=dev
```

The command creates a project with the core, the admin panel, the customer account area and a theme. [Installation](docs/installation.md) shows step by step how to connect a database, create an administrator and set up the web server.

## Requirements

- PHP 8.4 or 8.5 with `bcmath`, `intl`, `mbstring`, `sodium`, `xmlwriter` and `zip`, on the command line also `pcntl` and `posix`
- Composer 2
- PostgreSQL, MySQL or MariaDB

A site works without the rest, but with `imagick` it processes uploaded photos, it can keep sessions in Valkey or Redis, and with the [GeoLite2-City](https://dev.maxmind.com/geoip/geolite2-free-geolocation-data) database it shows the city an account was signed in from.

## What works without modules

- Sign-up and sign-in with email or phone. Users confirm the email and the phone by a code or a link and recover a forgotten password themselves.
- A list of open sessions: the device and the city of each sign-in. Any of them can be ended.
- An administrator can sign in to the site as a user.
- Settings in the admin panel and in the console. Keys and passwords of external services are stored encrypted in the database.
- Notifications. They aren't sent during quiet hours, everything sent is logged, and bounced emails are tracked.
- Installing, updating and disabling modules from the admin panel.
- Sitemap, meta tags and structured data for search engines.
- English and Russian interface. Site texts are edited in the admin panel.

The admin panel, the customer account area and the theme are modules too, and you can put your own in place of any of them.

## Modules

| What it adds | Packages |
|---|---|
| Pages made of blocks and a visual editor for them | `pages`, `builder` |
| A site builder for users: everyone builds a site of their own in the account, approved ones get into the template catalog | `builder-projects` |
| A request form on any page, in the admin panel a request has a stage, a manager and a deadline | `leads` |
| Online shop: products with photos and variants, a cart, delivery and pickup | `shop` |
| Product stock: nobody can order more than there is, a product that ran out is marked | `stock` |
| Online payments through T-Bank and YooKassa, payment by transfer | `payments`, `tbank`, `yookassa`, `bank-transfer` |
| Customer balance: online top-ups and operation history | `balance` |
| Invoices and acts for companies: company details are found by INN, payments are marked from the bank statement | `organizations`, `invoices`, `dadata`, `sber`, `tbank-business` |
| Sign-in with VK ID, Yandex ID, Sber ID and Telegram | `vk-id`, `yandex-id`, `sber-id`, `telegram` |
| Customer account in Telegram, as a mini app of the bot | `telegram-app` |
| SMS through SMSPilot and MTS Marketolog | `sms-pilot`, `mts-marketolog` |
| Notifications from a bot in Telegram and MAX | `telegram-bot`, `max-bot` |
| Mailing to chosen users by email, SMS and bots | `mailing` |
| Support requests with files and a knowledge base | `support` |
| Captcha: Yandex SmartCaptcha, Cloudflare Turnstile or hCaptcha | `smart-captcha`, `turnstile`, `hcaptcha` |
| Yandex Metrica and Google Analytics | `yandex-metrika`, `google-analytics` |
| Parts of a page update as soon as the data changes, without reloading | `realtime`, `centrifugo` |
| API for a mobile app and push notifications | `mobile`, `expo` |
| PDF documents | `dompdf` |
| Public extension catalog | `extensions` |
| Publishing the site catalog as listings on OPOTOPO | `opotopo` |

The package `adzercms/<name>` is in `packages/<name>`. The same directory has the packages that aren't feature modules:

- `core` and `contracts` — the core and the interfaces modules depend on
- `admin`, `cabinet`, `theme` — the default admin panel, customer account area and theme
- `skeleton` and `module-skeleton` — starting points for a site and a module
- `morphology` and `morphology-ru` — Russian word forms: the pymorphy3 analyzer rewritten in PHP and the OpenCorpora dictionary

## Documentation

- [Installation](docs/installation.md)
- [Modules: enabling and settings](docs/modules.md)
- [Writing your own module](docs/module-development.md)
- [Extending the shop](packages/shop/docs/extending.md)
- [Publishing an extension in the catalog](packages/extensions/docs/publishing.md)
- [Engine development](docs/engine-development.md)

## Contributing

Report bugs in the issues of this repository and send pull requests here: the repositories of single packages are read-only. The rules are in [CONTRIBUTING.md](CONTRIBUTING.md) and [CODE_OF_CONDUCT.md](CODE_OF_CONDUCT.md), and [SECURITY.md](SECURITY.md) explains how to report a vulnerability. [CHANGELOG.md](CHANGELOG.md) lists what has changed.

## License

[MIT](LICENSE). The [license](packages/morphology/LICENSE) of `morphology` includes the notices of pymorphy3 and DAWG-Python, the `morphology-ru` dictionary is under [CC BY-SA 3.0](packages/morphology-ru/LICENSE).

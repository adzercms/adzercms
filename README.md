# AdzerCMS

[![CI](https://github.com/adzercms/adzercms/actions/workflows/ci.yml/badge.svg)](https://github.com/adzercms/adzercms/actions/workflows/ci.yml)

English | [Русский](README.ru.md)

AdzerCMS is a free open-source engine on Symfony for websites, online shops and customer accounts. Accounts, sign-in, settings and notifications are in the core, other features are added as modules. A module is a regular Composer package, so a project installs only what it needs.

Version 1.0 isn't out yet, and the interfaces for modules may change before it is.

Demos of ready-made sites and the extension catalog are on [adzercms.com](https://adzercms.com).

## What you get from the start

- Sign-up and sign-in with email or phone, password recovery, email and phone confirmation by code or link
- A list of sessions with device and city, sign-out from any of them
- An admin panel, a customer account area and a theme; each of them can be replaced with your own
- Administrators can sign in as a user
- Settings in the admin panel and in the console, secrets are stored encrypted in the database
- Notifications with quiet hours, a delivery log and tracking of bounced emails
- Installing, updating and disabling modules from the admin panel
- Sitemap, meta tags and structured data for search engines
- English and Russian, and site texts can be changed in the admin panel

## Modules

| Feature | Packages |
|---|---|
| Site pages made of blocks and a visual page builder | `pages`, `builder` |
| Sites users build in the page builder of their account and a catalog of their templates | `builder-projects` |
| Website leads: stages, managers, deadlines | `leads` |
| Online shop with a cart, delivery and pickup | `shop` |
| Online payments through T-Bank and YooKassa, payment by transfer | `payments`, `tbank`, `yookassa`, `bank-transfer` |
| Customer balance with top-ups and operation history | `balance` |
| Invoices and acts for companies, company details by INN, payments confirmed by the bank statement | `organizations`, `invoices`, `dadata`, `sber`, `tbank-business` |
| Sign-in with VK ID, Yandex ID, Sber ID and Telegram | `vk-id`, `yandex-id`, `sber-id`, `telegram` |
| Customer account inside Telegram as a mini app | `telegram-app` |
| SMS through SMSPilot and MTS Marketolog | `sms-pilot`, `mts-marketolog` |
| Notifications through Telegram and MAX bots | `telegram-bot`, `max-bot` |
| Mailings to chosen users | `mailing` |
| Support requests and a knowledge base | `support` |
| Yandex SmartCaptcha, Cloudflare Turnstile and hCaptcha | `smart-captcha`, `turnstile`, `hcaptcha` |
| Yandex Metrica and Google Analytics counters | `yandex-metrika`, `google-analytics` |
| Page updates without reloading | `realtime`, `centrifugo` |
| API and push notifications for a mobile app | `mobile`, `expo` |
| PDF documents | `dompdf` |
| Extension catalog and publishing site catalogs on OPOTOPO | `extensions`, `opotopo` |

The package `adzercms/<name>` is in the directory `packages/<name>`. Besides the modules, there are:

- `core` and `contracts` — the core and the interfaces for modules
- `admin`, `cabinet`, `theme` — the default admin panel, customer account area and theme
- `skeleton` and `module-skeleton` — templates of a new site and a new module
- `morphology` and `morphology-ru` — Russian word forms: the pymorphy3 analyzer in PHP and the OpenCorpora dictionary

## Requirements

- PHP 8.4 or 8.5 with `bcmath`, `intl`, `mbstring`, `sodium`, `xmlwriter` and `zip`, on the command line also `pcntl` and `posix`
- Composer 2
- MySQL, MariaDB or PostgreSQL
- Optional: `imagick` for uploaded photos, Valkey or Redis for sessions and [GeoLite2-City](https://dev.maxmind.com/geoip/geolite2-free-geolocation-data) to show the sign-in city

## New site

```sh
composer create-project adzercms/skeleton my-site --stability=dev
```

How to connect the database, create an administrator and turn on the scheduler is described in [Installation](docs/installation.md).

## Documentation

- [Installation](docs/installation.md)
- [Modules: enabling and settings](docs/modules.md)
- [Writing your own module](docs/module-development.md)
- [Extending the shop](packages/shop/docs/extending.md)
- [Publishing an extension in the catalog](packages/extensions/docs/publishing.md)
- [Engine development](docs/engine-development.md)

## Contributing

Issues and pull requests are accepted in this repository, the repositories of single packages are read-only copies. See [CONTRIBUTING.md](CONTRIBUTING.md), [SECURITY.md](SECURITY.md) and [CODE_OF_CONDUCT.md](CODE_OF_CONDUCT.md). Changes are listed in [CHANGELOG.md](CHANGELOG.md).

## License

[MIT](LICENSE). The [license](packages/morphology/LICENSE) of `morphology` includes the notices of pymorphy3 and DAWG-Python, the `morphology-ru` dictionary is under [CC BY-SA 3.0](packages/morphology-ru/LICENSE).

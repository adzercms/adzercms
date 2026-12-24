# AdzerCMS

[![CI](https://github.com/adzercms/adzercms/actions/workflows/ci.yml/badge.svg)](https://github.com/adzercms/adzercms/actions/workflows/ci.yml)

[English](README.md) | Русский

AdzerCMS — бесплатный открытый движок на Symfony для сайтов, интернет-магазинов и личных кабинетов. Аккаунты, вход, настройки и уведомления есть в ядре, остальные функции подключаются модулями. Модуль — это обычный пакет Composer, поэтому проект ставит только то, что ему нужно.

Версия 1.0 ещё не вышла, и до её выхода интерфейсы для модулей могут измениться.

Демо готовых сайтов и каталог расширений — на [adzercms.com](https://adzercms.com).

## Что есть сразу

- Регистрация и вход по почте или телефону, восстановление доступа, подтверждение почты и телефона кодом или ссылкой
- Список сеансов с устройством и городом, выход из любого из них
- Админка, личный кабинет и тема оформления; каждую из этих частей можно заменить своей
- Вход администратора от имени пользователя
- Настройки в админке и в консоли, секреты хранятся в базе зашифрованными
- Уведомления с тихими часами, журналом отправки и учётом возвращённых писем
- Установка, обновление и отключение модулей из админки
- Карта сайта, мета-теги и разметка для поисковиков
- Русский и английский языки, тексты сайта можно изменить в админке

## Модули

| Возможность | Пакеты |
|---|---|
| Страницы сайта из блоков и визуальный конструктор | `pages`, `builder` |
| Сайты, которые пользователи собирают в конструкторе своего кабинета, и каталог их шаблонов | `builder-projects` |
| Заявки с сайта: этапы, менеджеры, сроки | `leads` |
| Интернет-магазин с корзиной, доставкой и самовывозом | `shop` |
| Онлайн-оплата через Т-Банк и ЮKassa, оплата переводом | `payments`, `tbank`, `yookassa`, `bank-transfer` |
| Баланс клиента с пополнением и историей операций | `balance` |
| Счета и акты для организаций, реквизиты по ИНН, оплата по выписке банка | `organizations`, `invoices`, `dadata`, `sber`, `tbank-business` |
| Вход через VK ID, Яндекс ID, Сбер ID и Telegram | `vk-id`, `yandex-id`, `sber-id`, `telegram` |
| Кабинет клиента внутри Telegram мини-приложением | `telegram-app` |
| SMS через SMSPilot и МТС Маркетолог | `sms-pilot`, `mts-marketolog` |
| Уведомления через ботов Telegram и MAX | `telegram-bot`, `max-bot` |
| Рассылки выбранным пользователям | `mailing` |
| Обращения в поддержку и база знаний | `support` |
| Капча Yandex SmartCaptcha, Cloudflare Turnstile и hCaptcha | `smart-captcha`, `turnstile`, `hcaptcha` |
| Счётчики Яндекс Метрики и Google Analytics | `yandex-metrika`, `google-analytics` |
| Обновление страниц без перезагрузки | `realtime`, `centrifugo` |
| API и push-уведомления для мобильного приложения | `mobile`, `expo` |
| Документы PDF | `dompdf` |
| Каталог расширений и размещение каталогов сайта на OPOTOPO | `extensions`, `opotopo` |

Пакет `adzercms/<имя>` лежит в каталоге `packages/<имя>`. Кроме модулей там есть:

- `core` и `contracts` — ядро и интерфейсы для модулей
- `admin`, `cabinet`, `theme` — админка, личный кабинет и тема по умолчанию
- `skeleton` и `module-skeleton` — шаблоны нового сайта и нового модуля
- `morphology` и `morphology-ru` — словоформы русского языка: анализатор pymorphy3 на PHP и словарь OpenCorpora

## Требования

- PHP 8.4 или 8.5 с расширениями `bcmath`, `intl`, `mbstring`, `sodium`, `xmlwriter` и `zip`, для командной строки ещё `pcntl` и `posix`
- Composer 2
- MySQL, MariaDB или PostgreSQL
- По желанию: `imagick` для загружаемых фото, Valkey или Redis для сессий и [GeoLite2-City](https://dev.maxmind.com/geoip/geolite2-free-geolocation-data), чтобы показывать город входа

## Новый сайт

```sh
composer create-project adzercms/skeleton my-site --stability=dev
```

Как подключить базу, создать администратора и включить планировщик, написано в [установке](docs/installation.ru.md).

## Документация

- [Установка](docs/installation.ru.md)
- [Модули: подключение и настройки](docs/modules.ru.md)
- [Как написать свой модуль](docs/module-development.ru.md)
- [Как расширить магазин](packages/shop/docs/extending.ru.md)
- [Как разместить расширение в каталоге](packages/extensions/docs/publishing.ru.md)
- [Разработка движка](docs/engine-development.ru.md)

## Участие

Issues и pull request'ы принимаются в этом репозитории, репозитории отдельных пакетов — копии только для чтения. Правила участия — на английском: [CONTRIBUTING.md](CONTRIBUTING.md), [SECURITY.md](SECURITY.md), [CODE_OF_CONDUCT.md](CODE_OF_CONDUCT.md). Изменения записаны в [CHANGELOG.md](CHANGELOG.md).

## Лицензия

[MIT](LICENSE). У `morphology` в [лицензии](packages/morphology/LICENSE) есть уведомления pymorphy3 и DAWG-Python, словарь `morphology-ru` распространяется под [CC BY-SA 3.0](packages/morphology-ru/LICENSE).

# AdzerCMS

[![CI](https://github.com/adzercms/adzercms/actions/workflows/ci.yml/badge.svg)](https://github.com/adzercms/adzercms/actions/workflows/ci.yml)

[English](README.md) | Русский

AdzerCMS — бесплатная CMS на PHP и Symfony. На ней можно сделать сайт компании, интернет-магазин или личный кабинет, где клиент видит свои заказы, счета и баланс и пишет в поддержку.

Сайт собирается из модулей. Компании, которой нужны страницы и приём заявок, хватит `pages` и `leads`, магазину понадобятся `shop` и модуль оплаты. Каждый модуль — пакет Composer. Если подходящего нет, его можно [написать самому](docs/module-development.ru.md).

Версия 1.0 ещё не вышла. До неё после обновления CMS может понадобиться поправить модули, которые вы написали сами.

Примеры сайтов и каталог модулей и тем — на [adzercms.com](https://adzercms.com).

## Новый сайт

```sh
composer create-project adzercms/skeleton my-site --stability=dev
```

Получится проект с админкой, личным кабинетом и темой по умолчанию. Дальше нужно подключить базу, создать администратора и настроить веб-сервер: [установка по шагам](docs/installation.ru.md).

## Требования

- Linux с программами `git` и `rsync`
- PHP 8.4 или 8.5 с расширениями `bcmath`, `intl`, `mbstring`, `sodium`, `xmlwriter` и `zip`, для командной строки ещё `pcntl` и `posix`
- Composer 2
- PostgreSQL и расширение PHP `pdo_pgsql` либо MySQL или MariaDB и расширение `pdo_mysql`

Для некоторых модулей:

- расширение `imagick` — для `pages`, `shop` и `organizations`. Без него Composer не установит эти модули. Сайт без этих модулей работает и без `imagick`, но загрузить фото профиля на нём нельзя
- расширение `gd` — для `dompdf`

Необязательно:

- Valkey или Redis — для хранения сессий
- база [GeoLite2-City](https://dev.maxmind.com/geoip/geolite2-free-geolocation-data) — чтобы показывать, из какого города вошли в аккаунт

## Что есть на любом сайте

Клиент входит по почте или телефону и сам восстанавливает забытый пароль. Аккаунты создаёт администратор или, если он это включил, сами посетители при регистрации. В кабинете клиент видит, с каких устройств открыт его аккаунт, и может выйти на любом из них.

Администратор ведёт пользователей, меняет настройки и тексты сайта, ставит и обновляет модули. Он может войти от имени клиента и увидеть его кабинет.

Сайт отправляет уведомления и ведёт их журнал, а в тихие часы ничего не отправляет. Карту сайта, мета-теги и разметку для поисковиков он создаёт сам. Интерфейс есть на русском и английском.

Вместо стандартных админки, кабинета и темы можно подключить свои.

## Модули

| Что добавляет | Пакеты |
|---|---|
| Страницы, которые собираются из блоков, и визуальный редактор для них | `pages`, `builder` |
| Окно заявки на любой странице. В админке у заявки есть этап, менеджер и срок, а с модулем оплаты клиент платит за неё по ссылке | `leads` |
| Интернет-магазин: товары с фото и вариантами, корзина, доставка и самовывоз | `shop` |
| Остатки товаров: заказать больше, чем есть, нельзя | `stock` |
| Оплата на сайте через Т-Банк и ЮKassa или банковским переводом | `payments`, `tbank`, `yookassa`, `bank-transfer` |
| Баланс, который клиент пополняет онлайн, и история операций | `balance` |
| Счета и акты для организаций. Реквизиты находятся по ИНН, оплата отмечается по выписке банка | `organizations`, `invoices`, `dadata`, `sber`, `tbank-business` |
| Вход через VK ID, Яндекс ID, Сбер ID и Telegram | `vk-id`, `yandex-id`, `sber-id`, `telegram` |
| Личный кабинет в мини-приложении Telegram | `telegram-app` |
| Обращения в поддержку с файлами и база знаний | `support` |
| Рассылка выбранным пользователям по почте, SMS и через ботов | `mailing` |
| Пользователь приглашает друзей своей ссылкой, а модуль магазина или ваш собственный начисляет ему за это вознаграждение | `referrals` |
| Уведомления от бота в Telegram и MAX | `telegram-bot`, `max-bot` |
| Посты о новых записях сайта в ваших каналах Telegram и MAX и в сообществе ВКонтакте | `posts`, `telegram-channel`, `max-channel`, `vk-community` |
| Отправка SMS через SMSPilot и МТС Маркетолог | `sms-pilot`, `mts-marketolog` |
| Капча Yandex SmartCaptcha, Cloudflare Turnstile или hCaptcha | `smart-captcha`, `turnstile`, `hcaptcha` |
| Счётчики Яндекс Метрики и Google Analytics | `yandex-metrika`, `google-analytics` |
| Обновление данных на открытой странице без перезагрузки | `realtime`, `centrifugo` |
| API для мобильного приложения и push-уведомления | `mobile`, `expo` |
| Документы в PDF | `dompdf` |
| Конструктор, в котором пользователи собирают свои сайты | `builder-projects` |
| Каталог модулей и тем, как на adzercms.com | `extensions` |
| Объявления на Опотопо для товаров магазина, ваших модулей и каталога модулей | `opotopo` |

Пакет `adzercms/<имя>` лежит в каталоге `packages/<имя>`. Кроме модулей из таблицы там есть:

- `core` и `contracts` — ядро и интерфейсы для модулей
- `admin`, `cabinet`, `theme` — стандартные админка, личный кабинет и тема
- `skeleton` и `module-skeleton` — шаблоны нового сайта и нового модуля
- `morphology`, `morphology-ru` и `morphology-en` — словоформы: pymorphy3, переписанный на PHP, словарь OpenCorpora для русского и SPECIALIST Lexicon для английского

## Документация

- [Установка сайта](docs/installation.ru.md)
- [Обслуживание сайта: обновления, резервные копии, планировщик](docs/maintenance.ru.md)
- [Модули: подключение и настройки](docs/modules.ru.md)
- [Как создать сайт: страницы, меню, документы](packages/pages/docs/guide.ru.md)
- [Как дать клиентам конструктор сайтов](packages/builder-projects/docs/guide.ru.md)
- [Как вести интернет-магазин](packages/shop/docs/guide.ru.md)
- [Как принимать оплату на сайте](packages/payments/docs/guide.ru.md)
- [Как выставлять счета и акты организациям](packages/invoices/docs/guide.ru.md)
- [Как публиковать посты в своих каналах](packages/posts/docs/guide.ru.md)
- [Как принимать заявки с сайта](packages/leads/docs/guide.ru.md)
- [Как запустить поддержку клиентов](packages/support/docs/guide.ru.md)
- [Как настроить уведомления и писать клиентам](packages/mailing/docs/guide.ru.md)
- [Как написать свой модуль](docs/module-development.ru.md)
- [Как расширить магазин](packages/shop/docs/extending.ru.md)
- [Посты из своего модуля и свои каналы](packages/posts/docs/extending.ru.md)
- [Как разместить расширение в каталоге](packages/extensions/docs/publishing.ru.md)
- [Разработка движка](docs/engine-development.ru.md)

## Участие

Нашли ошибку — напишите в [issues](https://github.com/adzercms/adzercms/issues). Pull request тоже отправляйте сюда: репозитории отдельных пакетов — копии только для чтения. Перед этим прочитайте [CONTRIBUTING.md](CONTRIBUTING.md) и [CODE_OF_CONDUCT.md](CODE_OF_CONDUCT.md), они на английском.

Об уязвимостях в issues не пишите, для них есть закрытая форма: [SECURITY.md](SECURITY.md).

Список изменений — в [CHANGELOG.md](CHANGELOG.md).

## Лицензия

[MIT](LICENSE). У `morphology` в [лицензии](packages/morphology/LICENSE) есть уведомления pymorphy3 и DAWG-Python, словарь `morphology-ru` распространяется под [CC BY-SA 3.0](packages/morphology-ru/LICENSE), словарь `morphology-en` — под [CC BY-SA 4.0 и условиями SPECIALIST NLP Tools](packages/morphology-en/LICENSE).

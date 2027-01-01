# Подключите внешний сервис

[English](services.md) | Русский

Инструкция по подключению сервиса, модуля для которого в AdzerCMS нет: SMS-компании, капчи, счётчика посещений, конвертера в PDF. Нужны знание PHP и Symfony и [первый модуль](../module-development.ru.md): как создать модуль, добавить тексты и запустить тесты, здесь не повторяется.

Сначала посмотрите раздел «Расширения» в админке: возможно, нужный модуль уже есть.

## Найдите свой сервис

Со всеми сервисами одного вида сайт работает одинаково. Когда владелец меняет одну компанию SMS на другую, регистрация, заказы и рассылки работают как прежде, меняется только модуль. Для этого модуль реализует интерфейс своего вида:

| Что делает сервис | Интерфейс | Что возвращает `kind()` | Переменная в `.env` | Пример |
|---|---|---|---|---|
| отправляет SMS | [`SmsGateway`](../../packages/contracts/src/Notice/SmsGateway.php) | `CoreKind::Sms` | `SMS_MODULES` | [`sms-pilot`](../../packages/sms-pilot/src) |
| отличает людей от роботов | [`CaptchaService`](../../packages/contracts/src/Captcha/CaptchaService.php) | `CoreKind::Captcha` | `CAPTCHA_MODULES` | [`turnstile`](../../packages/turnstile/src) |
| считает посещения | [`Counter`](../../packages/contracts/src/Analytics/Counter.php) | `CoreKind::Analytics` | `ANALYTICS_MODULES` | [`google-analytics`](../../packages/google-analytics/src) |
| превращает HTML в PDF | [`Pdf`](../../packages/contracts/src/Ui/Pdf.php) | `CoreKind::Pdf` | `PDF_MODULE` | [`dompdf`](../../packages/dompdf/src) |
| [пускает людей на сайт](sign-in.ru.md) | [`LoginService`](../../packages/contracts/src/Login/LoginService.php) | `CoreKind::Login` | `LOGIN_MODULES` | [`yandex-id`](../../packages/yandex-id/src) |
| [отправляет сообщения от бота](notifications.ru.md#подключите-бота-другого-мессенджера) | [`BotGateway`](../../packages/contracts/src/Notice/BotGateway.php) | `CoreKind::Bot` | `BOT_MODULES` | [`telegram-bot`](../../packages/telegram-bot/src) |
| принимает оплату | [`AcquiringService`](../../packages/payments/src/Acquiring/AcquiringService.php) | `PaymentKind::Acquiring` | `PAYMENT_MODULE` | [`yookassa`](../../packages/yookassa/src) |
| сообщает о деньгах, которые пришли на счёт в банке | [`BankService`](../../packages/invoices/src/BankService.php) | `BankKind::Bank` | `BANK_MODULE` | [`tbank-business`](../../packages/tbank-business/src) |
| находит организацию по ИНН | [`DirectoryService`](../../packages/organizations/src/DirectoryService.php) | `DirectoryKind::Directory` | `DIRECTORY_MODULES` | [`dadata`](../../packages/dadata/src) |
| [доставляет push-уведомления](mobile-app.ru.md#подключите-другой-сервис-уведомлений) | [`PushDelivery`](../../packages/mobile/src/PushDelivery.php) | `PushKind::Delivery` | `PUSH_MODULE` | [`expo`](../../packages/expo/src) |
| [сообщает открытым страницам об изменениях](realtime.ru.md#подключите-другой-сервер-обновлений) | [`RealtimeHub`](../../packages/realtime/src/RealtimeHub.php) | `HubKind::Hub` | `HUB_MODULE` | [`centrifugo`](../../packages/centrifugo/src) |

Последние пять интерфейсов лежат в модулях `payments`, `invoices`, `organizations`, `mobile` и `realtime`, поэтому добавьте пакет такого модуля в `require` своего. `AcquiringService`, `BankService` и `PushDelivery` берут поля для ключей из `settingFields()`, как [первый модуль](../module-development.ru.md#добавить-настройку). Имя такого поля составлено из вида, модуля и самого поля, например `payment.yookassa.shop_id`.

Если сервис не подходит ни к одному виду, например CRM, в которую должен попадать каждый заказ, напишите обычный модуль, как `Hours`, и обращайтесь к сервису из него. Чтобы люди не ждали ответа сервиса при открытии страницы, посмотрите раздел [«Данные внешнего сервиса»](page-elements.ru.md#данные-внешнего-сервиса).

## Отправляйте SMS через другую компанию

Пример — придуманная SMS-компания Pigeon. Настоящие адреса и ответы возьмите из документации своего сервиса.

### 1. Создайте модуль

Создайте из шаблона модуль `acme/pigeon`, как [первый модуль](../module-development.ru.md#создать-модуль). Назовите его `SMS через Pigeon`. По шаблону получается модуль, который добавляет сайту функцию, поэтому в двух местах укажите, что этот модуль отправляет SMS.

В файле `modules/pigeon/src/PigeonBundle.php` измените то, что возвращает `kind()`:

```php
public static function kind(): Kind
{
    return CoreKind::Sms;
}
```

В файле `modules/pigeon/composer.json` после `require` добавьте раздел:

```json
"provide": {
    "adzercms/sms-implementation": "1.0.0"
},
```

Модули, которые не могут работать без SMS, требуют `adzercms/sms-implementation`, а этот раздел сообщает Composer, что ваш пакет подойдёт. `1.0.0` — версия интерфейсов AdzerCMS, а не вашего модуля, поэтому не меняйте её, когда выпускаете новые версии. Без этого раздела сайт не соберётся: `module package acme/pigeon does not provide adzercms/sms-implementation of its kind`.

### 2. Напишите отправку сообщения

Создайте файл `modules/pigeon/src/PigeonGateway.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Pigeon;

use AdzerCMS\Contracts\Module\Credentials;
use AdzerCMS\Contracts\Notice\SmsFailed;
use AdzerCMS\Contracts\Notice\SmsGateway;
use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Contracts\Setting\Guided;
use AdzerCMS\Contracts\Setting\Type;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

use function Symfony\Component\Translation\t;

final readonly class PigeonGateway implements SmsGateway, Guided
{
    private const API = 'https://api.pigeon.example';
    private const TOKEN = 'token';
    private const SENDER = 'sender';

    public function __construct(private HttpClientInterface $http)
    {
    }

    public function credentials(): array
    {
        return [
            new Field(self::TOKEN, t('pigeon.setting.token'), Type::Secret, required: true),
            new Field(self::SENDER, t('pigeon.setting.sender')),
        ];
    }

    public function guide(): array
    {
        return [t('pigeon.guide.token'), t('pigeon.guide.sender')];
    }

    public function send(Credentials $credentials, string $phone, string $text): void
    {
        $this->request($credentials, 'POST', '/messages', [
            'json' => ['to' => $phone, 'from' => $credentials->get(self::SENDER), 'text' => $text],
        ]);
    }

    public function contract(Credentials $credentials): array
    {
        $account = $this->request($credentials, 'GET', '/account');

        return ['id' => (string) $account['contract'], 'balance' => (string) $account['balance']];
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array<string, mixed>
     */
    private function request(Credentials $credentials, string $method, string $path, array $options = []): array
    {
        try {
            $response = $this->http->request($method, self::API.$path, [
                'auth_bearer' => $credentials->get(self::TOKEN),
                'max_duration' => 15,
            ] + $options);
            $status = $response->getStatusCode();
            $answer = $response->toArray(false);
        } catch (ExceptionInterface $failure) {
            throw new SmsFailed($failure->getMessage(), previous: $failure);
        }

        return $status < 400 ? $answer : throw new SmsFailed(\sprintf('Pigeon refused with code %d: %s', $status, $answer['error'] ?? ''));
    }
}
```

- `credentials()` перечисляет поля, которые заполнит администратор. К ним сайт сам добавляет переключатель «Активен». Пока поле с `required` пустое, сайт считает модуль выключенным
- `guide()` возвращает шаги, по которым администратор получит ключи. Сайт показывает их над полями
- `send()` получает заполненные поля, номер телефона и готовый текст. В номере только цифры, первой стоит цифра страны: `79991234567`
- Если Pigeon не принял сообщение, `send()` бросает `SmsFailed`. Его текст попадёт в журнал сообщений, поэтому запишите туда ответ сервиса, но не токен. Исключение другого класса сломает страницу, которую открыл человек, поэтому код ловит и ошибки клиента HTTP
- `max_duration` ограничивает запрос 15 секундами: пока сообщение отправляется, человек ждёт открытия страницы
- `contract()` возвращает сведения о вашем договоре с компанией, а модуль `mailing` показывает их администратору. Он знает ключи `id`, `name`, `email`, `phone`, `balance` и `senders`. Если сервис таких сведений не даёт, верните пустой массив

Класс с методом `credentials()` в модуле может быть только один. Если у Pigeon есть ещё и бот в мессенджере, напишите для него второй модуль.

### 3. Напишите тексты

Добавьте тексты в оба файла перевода, `modules/pigeon/translations/messages+intl-icu.en.xlf` и `messages+intl-icu.ru.xlf`:

- `pigeon.setting.token` — «Токен API»
- `pigeon.setting.sender` — «Имя отправителя»
- `pigeon.guide.token` — `Откройте https://pigeon.example/settings, нажмите «Новый токен» и скопируйте токен в поле «Токен API»`
- `pigeon.guide.sender` — `Откройте https://pigeon.example/senders и скопируйте одобренное имя в поле «Имя отправителя». Если поле пустое, Pigeon отправляет сообщения от своего имени`

Администратор может видеть сайт сервиса впервые. Указывайте полный адрес страницы, называйте кнопки и поля так, как они подписаны на экране, и каждое действие делайте отдельным шагом.

### 4. Включите модуль

Добавьте пакет на сайт:

```sh
composer require acme/pigeon:@dev
```

Впишите имя модуля в `.env`:

```dotenv
SMS_MODULES=Pigeon
```

Если в этой переменной уже есть другой модуль, поставьте свой первым: когда включены оба, сообщения отправляет первый.

Откройте в админке «Настройки». В части «Интеграции», в группе «Шлюз SMS» выберите «SMS через Pigeon». Над полями стоят шаги из `guide()`. Введите токен, в поле «Активен» выберите «Включено» и сохраните. То же самое из консоли:

```sh
printf '%s' "$PIGEON_TOKEN" | bin/console adzercms:setting sms.pigeon.token --stdin
bin/console adzercms:setting sms.pigeon.enabled 1
```

Имя настройки составлено из вида, модуля и поля.

Теперь откройте свой профиль и на вкладке «Контакты» добавьте номер телефона: сайт отправит на него код. Если сообщение не пришло, причину покажет админка в разделе «Уведомления», на вкладке «Журнал». Этот раздел добавляет модуль `mailing`. С придуманным адресом из примера в журнале будет `Could not resolve host: api.pigeon.example`. Кнопка «Обновить» там же вызывает `contract()` и показывает остаток на счёте.

### 5. Напишите тест

Тест не должен отправлять настоящие сообщения. Передайте классу клиент HTTP, который отвечает вместо сервиса, `modules/pigeon/tests/PigeonGatewayTest.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Pigeon\Tests;

use Acme\Pigeon\PigeonGateway;
use AdzerCMS\Contracts\Module\Credentials;
use AdzerCMS\Contracts\Notice\SmsFailed;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;

final class PigeonGatewayTest extends TestCase
{
    public function testMessageGoesToService(): void
    {
        $answer = new JsonMockResponse(['id' => 42]);

        $this->send($answer);

        self::assertSame('https://api.pigeon.example/messages', $answer->getRequestUrl());
        self::assertSame('{"to":"79991234567","from":"HOURS","text":"Code 1234"}', $answer->getRequestOptions()['body']);
    }

    public function testRefusalReachesTheJournal(): void
    {
        $this->expectExceptionObject(new SmsFailed('Pigeon refused with code 402: no money left'));

        $this->send(new JsonMockResponse(['error' => 'no money left'], ['http_code' => 402]));
    }

    private function send(JsonMockResponse $answer): void
    {
        (new PigeonGateway(new MockHttpClient($answer)))
            ->send(new Credentials(['token' => 'secret', 'sender' => 'HOURS']), '79991234567', 'Code 1234');
    }
}
```

Расскажите сайту о тестах нового модуля, [как вы делали для первого](../module-development.ru.md#написать-тест), и запустите `vendor/bin/adzercms-check`. Проверка назовёт пакеты, которые нужно добавить в `require` модуля: `symfony/http-client-contracts` и `symfony/translation`.

## Добавьте капчу

Пример — Google reCAPTCHA, она не даёт роботам регистрироваться и отправлять заявки. Капча появится во всех формах, открытых каждому: в регистрации, восстановлении пароля, заявках, заказах магазина.

Создайте модуль `acme/recaptcha`. Его `kind()` возвращает `CoreKind::Captcha`, в `provide` стоит `adzercms/captcha-implementation`, а класс лежит в файле `modules/recaptcha/src/RecaptchaService.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Recaptcha;

use AdzerCMS\Contracts\Captcha\CaptchaService;
use AdzerCMS\Contracts\Captcha\Key;
use AdzerCMS\Contracts\Captcha\Size;
use AdzerCMS\Contracts\Setting\Guided;

use function Symfony\Component\Translation\t;

final readonly class RecaptchaService implements CaptchaService, Guided
{
    public function credentials(): array
    {
        return [Key::Site->field(), Key::Secret->field()];
    }

    public function guide(): array
    {
        return [t('recaptcha.guide.site'), t('recaptcha.guide.keys')];
    }

    public function script(string $onload): string
    {
        return 'https://www.google.com/recaptcha/api.js?render=explicit&onload='.$onload;
    }

    public function api(): string
    {
        return 'grecaptcha';
    }

    public function sizes(): array
    {
        return [new Size(304, 78, 'normal'), new Size(164, 144, 'compact')];
    }

    public function origins(): array
    {
        return ['https://www.google.com', 'https://www.gstatic.com'];
    }

    public function field(): string
    {
        return 'g-recaptcha-response';
    }

    public function verifier(): string
    {
        return 'https://www.google.com/recaptcha/api/siteverify';
    }

    public function payload(string $token, string $ip): array
    {
        return ['response' => $token, 'remoteip' => $ip];
    }

    public function accepted(array $answer): bool
    {
        return true === ($answer['success'] ?? null);
    }

    public function secretRefused(int $status, array $answer): null
    {
        return null;
    }
}
```

- `credentials()` возвращает два готовых поля, «Ключ страницы» и «Ключ проверки». Оба обязательны, их подписи уже переведены
- `script()` возвращает адрес скрипта сервиса. Скрипт не должен рисовать капчу сам. Когда он готов, он вызывает функцию, имя которой передано в `$onload`
- `api()` — имя объекта JavaScript, который создаёт скрипт. Сайт вызывает его метод `render()` для каждой формы
- `sizes()` перечисляет размеры капчи от широкого к узкому: ширину и высоту в пикселях и имя, которым размер называет сервис. Сайт берёт первый размер, который помещается в форму, передаёт его имя в `render()` параметром `size` и держит место свободным, пока сервис рисует капчу, — страница не прыгает. Если капча сама подстраивается под ширину формы, имена не нужны: перечислите ширины, на которых меняется её высота
- `origins()` перечисляет сайты, с которых капча загружает скрипты, стили и фреймы. Остальные браузер блокирует
- `field()` — имя поля формы, в которое капча записывает ответ посетителя
- `verifier()` — адрес, на который сайт отправляет этот ответ для проверки. В запросе есть ключ проверки в поле `secret` и всё, что вернул `payload()`
- `accepted()` получает ответ сервиса и возвращает `true`, если посетитель прошёл проверку
- `secretRefused()` помогает администратору заметить ошибку в ключе проверки. Когда открывается страница настроек, сайт отправляет сервису заведомо неверный ответ посетителя, а то, что сервис ответил, передаёт в этот метод. Верните `true`, если сервис не узнал ключ, `false`, если узнал, и `null`, если понять нельзя. reCAPTCHA с любым ключом отвечает одинаково, поэтому здесь метод всегда возвращает `null`

Добавьте пакет, впишите в `.env` строку `CAPTCHA_MODULES=Recaptcha` и введите ключи в настройках. Для пробы возьмите [ключи, которые Google даёт для тестов](https://developers.google.com/recaptcha/docs/faq): с ними проходит любой ответ. Под полями настроек видна капча, такая же, как у посетителей. С ключами для тестов там стоит и предупреждение, что сервис пропускает любой ответ.

- Если сервис не отвечает, никто не сможет отправить форму: сайт ответит «Подтвердите, что вы не робот». Выключите модуль, и формы заработают без капчи
- Чтобы защитить форму своего модуля, выведите в ней `{{ form_guard() }}`, а в контроллере вызовите `AdzerCMS\Core\Ui\PublicForm::refusal($request, 'pigeon')`. Метод вернёт причину, если посетитель не прошёл капчу или отправил форму больше 5 раз за 10 минут. Второй аргумент — любое имя формы

## Считайте посещения

Пример — счётчик GoatCounter. Создайте модуль `acme/goatcounter`. Его `kind()` возвращает `CoreKind::Analytics`, в `provide` стоит `adzercms/analytics-implementation`, а класс лежит в файле `modules/goatcounter/src/GoatCounter.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Goatcounter;

use AdzerCMS\Contracts\Analytics\Counter;
use AdzerCMS\Contracts\Module\Credentials;
use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Contracts\Ui\ContentSource;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

final readonly class GoatCounter implements Counter
{
    public function name(): TranslatableInterface
    {
        return t('goatcounter.name');
    }

    public function credentials(): array
    {
        return [new Field('code', t('goatcounter.setting.code'), required: true)];
    }

    public function entry(): string
    {
        return 'acme/goatcounter';
    }

    public function settings(Credentials $credentials): array
    {
        return ['address' => 'https://'.rawurlencode($credentials->get('code')).'.goatcounter.com/count'];
    }

    public function origins(): array
    {
        return [
            ContentSource::SCRIPT => ['https://gc.zgo.at'],
            ContentSource::CONNECT => ['https://*.goatcounter.com'],
            ContentSource::IMG => ['https://*.goatcounter.com'],
        ];
    }
}
```

Сам счётчик запускает скрипт `modules/goatcounter/public/counter.js`:

```js
export default ({address}) => {
    const script = document.createElement('script');
    script.async = true;
    script.src = 'https://gc.zgo.at/count.js';
    script.dataset.goatcounter = address;
    document.head.append(script);
};
```

Дайте скрипту имя в файле `modules/goatcounter/importmap.php`:

```php
<?php

return [
    'acme/goatcounter' => ['path' => 'bundles/goatcounter/counter.js'],
];
```

- `entry()` возвращает имя скрипта из `importmap.php`. В `path` имя модуля после `bundles/` пишется строчными буквами
- `settings()` возвращает значения, которые получит скрипт. Их увидит любой посетитель в коде страницы, поэтому секретные ключи туда не передавайте
- `origins()` перечисляет сайты, с которых счётчик загружает скрипты и картинки и на которые отправляет данные. [Все константы](page-elements.ru.md#скрипты-и-содержимое-с-других-сайтов)
- `name()` возвращает название для плашки внизу страницы: «Сайт использует cookie для статистики посещений: GoatCounter»

Добавьте пакет, впишите в `.env` строку `ANALYTICS_MODULES=Goatcounter`, введите код сайта и включите модуль. Код — это начало вашего адреса в GoatCounter: `demo` в `demo.goatcounter.com`. Несколько счётчиков могут работать одновременно.

Откройте сайт в приватном окне: администраторов и роботов сайт не считает. Страница загрузит `count.js`. На вашем компьютере в консоли браузера появится `goatcounter: not counting because of: localhost`. Значит, счётчик подключён, а считать он начнёт, когда у сайта будет настоящий адрес.

### Покажите посещаемость в админке

Если сервис отдаёт статистику через API, выведите её на главную страницу админки. Напишите класс с интерфейсом `AdzerCMS\Contracts\Analytics\Traffic`, и там появится вкладка «Посещаемость» с числом посетителей, визитов и просмотров по дням, неделям или месяцам.

- `available()` возвращает `true`, когда администратор заполнил всё, что нужно для API. Заполненные поля вернёт `AdzerCMS\Core\Module\Switches::first(GoatCounter::class)`: первый элемент — счётчик, второй — его `Credentials`. Если счётчик выключен, метод вернёт `null`
- `report()` получает первый и последний день и шаг, а возвращает `Report`: числа за весь срок, числа по каждому шагу и день, с которого есть статистика. Итог запросите у сервиса отдельно, а не складывайте из шагов: человек, который заходил в понедельник и во вторник, за неделю один посетитель
- Если сервис отказал, верните `AdzerCMS\Contracts\Refusal` с причиной. Администратор увидит её вместо таблицы

Готовый пример — [отчёт Яндекс Метрики](../../packages/yandex-metrika/src/YandexMetrikaTraffic.php). Если отчёт есть у нескольких модулей, вкладка покажет первый доступный.

## Создавайте PDF другим способом

Счета и [документы других модулей](pdf.ru.md) превращает в PDF модуль `dompdf`. Вёрстку на flexbox и grid Dompdf не поддерживает, а WeasyPrint поддерживает. Создайте модуль `acme/weasyprint`. Его `kind()` возвращает `CoreKind::Pdf`, в `provide` стоит `adzercms/pdf-implementation`, а класс лежит в файле `modules/weasyprint/src/WeasyPrint.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Weasyprint;

use AdzerCMS\Contracts\Ui\Pdf;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\Process\Process;

#[AsAlias]
final readonly class WeasyPrint implements Pdf
{
    public function file(string $html): string
    {
        return (new Process(['weasyprint', '--allowed-protocols', 'data', '-', '-'], input: $html))->mustRun()->getOutput();
    }
}
```

- `file()` получает HTML документа и возвращает содержимое файла PDF
- `#[AsAlias]` делает этот класс конвертером сайта
- Картинки сайт вставляет прямо в HTML, поэтому конвертеру не нужны ни сеть, ни диск. `--allowed-protocols data` запрещает и то и другое: если клиент подсунет в документ адрес файла на вашем сервере, этот файл не попадёт в PDF. Параметр есть в WeasyPrint начиная с версии 68

Установите WeasyPrint на сервер и впишите в `.env` строку `PDF_MODULE=Weasyprint` вместо `Dompdf`: конвертер на сайте только один. Настроек у этого модуля нет.

## Дайте другим разработчикам подключать сервисы к вашему модулю

Пример: модуль `Hours` показывает праздники, а сайты в разных странах берут их из разных календарей. Опишите, что календарь должен уметь, и каждый сможет написать модуль для своего.

Опишите новый вид модулей в файле `modules/hours/src/HolidayKind.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours;

use AdzerCMS\Contracts\Module\Kind;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

enum HolidayKind: string implements Kind
{
    case Calendar = 'HOLIDAY_MODULES';

    public function key(): string
    {
        return 'holiday';
    }

    public function label(): TranslatableInterface
    {
        return t('hours.holiday_kind');
    }

    public function environment(): string
    {
        return $this->value;
    }

    public function single(): bool
    {
        return false;
    }
}
```

Назовите этот вид в файле `modules/hours/src/HoursBundle.php`:

```php
public static function kinds(): array
{
    return [HolidayKind::Calendar];
}
```

Интерфейс календаря — `modules/hours/src/HolidayCalendar.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours;

use AdzerCMS\Contracts\Module\Credentials;
use AdzerCMS\Contracts\Module\Switchable;

interface HolidayCalendar extends Switchable
{
    /** @return array<string, string> */
    public function days(Credentials $credentials, int $year): array;
}
```

Ваш модуль спрашивает праздники у календаря, который включил владелец, `modules/hours/src/HolidayCalendars.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours;

use AdzerCMS\Core\Module\Switches;

final readonly class HolidayCalendars
{
    public function __construct(private Switches $switches)
    {
    }

    /** @return array<string, string> */
    public function days(int $year): array
    {
        $chosen = $this->switches->first(HolidayCalendar::class);
        if (null === $chosen) {
            return [];
        }
        [$calendar, $credentials] = $chosen;

        return $calendar->days($credentials, $year);
    }
}
```

- `HOLIDAY_MODULES` — переменная в `.env`, в которой владелец перечислит календари
- `key()` входит в имена: в `provide` календаря стоит `adzercms/holiday-implementation`, а его настройки называются `holiday.<модуль>.<поле>`. Ни ключ, ни переменная не должны совпадать с ключом и переменной другого вида
- `label()` — заголовок над календарями в настройках, например «Календарь праздников»
- `single()` возвращает `true`, если на сайте может работать только один модуль этого вида
- `Switchable` даёт календарю метод `credentials()`. Поля и переключатель сайт нарисует сам, как для Pigeon
- `Switches::first()` возвращает первый включённый модуль вместе с его заполненными полями или `null`, если включённых нет. `Switches::enabled()` возвращает все включённые

Автор календаря добавляет `acme/hours` в `require`, возвращает `HolidayKind::Calendar` из `kind()` и реализует `HolidayCalendar`. Если вы потом измените этот интерфейс, [чужие модули могут сломаться](../module-development.ru.md#зависимости).

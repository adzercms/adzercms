# Вход через другой сервис

[English](sign-in.md) | Русский

Это руководство для разработчиков модулей. Вы сделаете так, чтобы люди входили на сайт с аккаунтом, который у них уже есть: в соцсети, на сервере компании, в мессенджере. Ещё вы научитесь заполнять форму именем и почтой из такого аккаунта.

Модули для Яндекс ID, VK ID, Сбер ID и Telegram уже есть, ищите их в разделе «Расширения» админки. Если вы ещё не написали ни одного модуля, начните с [первого модуля](../module-development.ru.md#первый-модуль). Там рассказано, как создать модуль, добавить тексты и запустить тесты, здесь это не повторяется.

## Добавьте кнопку входа

Допустим, у сотрудников компании есть аккаунты на её сервере [Keycloak](https://www.keycloak.org), с ними они открывают почту и документы. С тем же аккаунтом они должны попадать и на ваш сайт.

Keycloak работает по стандарту OpenID Connect. Этому стандарту следуют и многие другие сервисы, например Google. Для такого сервиса возьмите код из этого руководства и замените адреса.

### 1. Создайте модуль

Создайте из шаблона модуль `acme/keycloak`, как [первый модуль](../module-development.ru.md#1-создайте-модуль-из-шаблона). Назовите его `Рабочий аккаунт`. По шаблону получается модуль, который добавляет сайту функцию, поэтому в двух местах укажите, что этот модуль пускает людей на сайт.

В файле `modules/keycloak/src/KeycloakBundle.php` измените то, что возвращает `kind()`:

```php
public static function kind(): Kind
{
    return CoreKind::Login;
}
```

В файле `modules/keycloak/composer.json` после `require` добавьте раздел. [Зачем он нужен](services.ru.md#1-создайте-модуль):

```json
"provide": {
    "adzercms/login-implementation": "1.0.0"
},
```

### 2. Напишите класс сервиса

Создайте файл `modules/keycloak/src/KeycloakLogin.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Keycloak;

use AdzerCMS\Contracts\Login\Authorization;
use AdzerCMS\Contracts\Login\Callback;
use AdzerCMS\Contracts\Login\Client;
use AdzerCMS\Contracts\Login\Exchange;
use AdzerCMS\Contracts\Login\LoginService;
use AdzerCMS\Contracts\Login\Profile;
use AdzerCMS\Contracts\Login\Redirects;
use AdzerCMS\Contracts\Module\Credentials;
use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Contracts\Setting\Guided;
use AdzerCMS\Contracts\Setting\Type;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

final readonly class KeycloakLogin implements LoginService, Guided
{
    private const REALM = 'realm';

    public function __construct(private Redirects $redirects)
    {
    }

    public function name(): TranslatableInterface
    {
        return t('keycloak.name');
    }

    public function color(): string
    {
        return '#1f5fa8';
    }

    public function credentials(): array
    {
        return [
            new Field(self::REALM, t('keycloak.setting.realm'), Type::Url, required: true),
            Client::Id->field(),
            Client::Secret->field(),
        ];
    }

    public function guide(): array
    {
        return [
            t('keycloak.guide.client'),
            t('keycloak.guide.redirect', ['url' => $this->redirects->uri($this)]),
            t('keycloak.guide.secret'),
            t('keycloak.guide.realm'),
        ];
    }

    public function authorization(Credentials $credentials): Authorization
    {
        return new Authorization($this->address($credentials, 'auth'), $credentials->get(Client::Id->value), 'openid email profile');
    }

    public function profile(Credentials $credentials, Callback $callback, Exchange $exchange): Profile
    {
        $token = $exchange->post($this->address($credentials, 'token'), [
            'grant_type' => 'authorization_code',
            'code' => $callback->code,
            'code_verifier' => $callback->secret,
            'redirect_uri' => $callback->redirect,
        ], Client::basic($credentials));

        $person = $exchange->claims(
            $token->text('id_token') ?? '',
            $this->address($credentials, 'certs'),
            $credentials->get(self::REALM),
            $credentials->get(Client::Id->value),
        );

        return new Profile(
            $person->text('sub') ?? '',
            email: $person->text('email'),
            firstName: $person->text('given_name'),
            lastName: $person->text('family_name'),
            account: $person->text('preferred_username'),
            emailVerified: '1' === $person->text('email_verified'),
        );
    }

    private function address(Credentials $credentials, string $action): string
    {
        return $credentials->get(self::REALM).'/protocol/openid-connect/'.$action;
    }
}
```

Сайт обращается к классу дважды. Когда человек нажимает кнопку, `authorization()` говорит, куда его отправить. Когда Keycloak возвращает человека на сайт, `profile()` узнаёт, кто пришёл.

- `authorization()` возвращает адрес страницы входа Keycloak, идентификатор вашего сайта в нём и список данных, которые сайт запрашивает
- В `$callback` лежит одноразовый код. `profile()` обменивает его на токен с данными человека. Сайт сам проверяет, что код получил тот же человек, который нажал кнопку
- `$exchange` отправляет запросы. Если Keycloak не ответил за 15 секунд или отказал, сайт вернёт человека на страницу входа и покажет причину, модулю делать это не нужно
- `claims()` проверяет подпись и срок `id_token` и возвращает данные из него. Аргументы — токен, адрес ключей Keycloak, адрес realm и идентификатор вашего сайта. Последние два должны в точности совпадать с теми, что записаны в токене. Без этой проверки токен, выданный другому сайту, открыл бы и ваш
- `text()` возвращает поле строкой или `null`, если поля нет или оно пустое. `true` превращается в `'1'`. Чтобы прочитать поле внутри другого, перечислите оба: `text('user', 'email')`
- `emailVerified` равен `true`, только когда сервис проверил, что почтовый ящик принадлежит этому человеку. Иначе любой мог бы указать в Keycloak чужую почту и попасть в чужой аккаунт на вашем сайте. Для телефона есть `phone` и `phoneVerified`
- `account` — имя, которое человек увидит в профиле рядом с названием сервиса, `picture` — адрес фотографии. Все аргументы `Profile`, кроме первого, необязательны
- `Client::Id->field()` и `Client::Secret->field()` — готовые поля «Идентификатор приложения» и «Секрет приложения» вместе с текстами
- `Redirects::uri()` возвращает адрес, на который сервис отправляет людей обратно, например `https://example.com/login/keycloak/callback`. Сервисы принимают только адреса из своих настроек, поэтому покажите его в шагах `guide()`

Положите логотип сервиса в файл `modules/keycloak/public/icon.svg`. На кнопке виден только логотип, на фоне цвета из `color()`. Белый логотип подходит к большинству цветов.

### 3. Напишите тексты

Добавьте тексты в оба файла перевода, `modules/keycloak/translations/messages+intl-icu.en.xlf` и `messages+intl-icu.ru.xlf`:

- `keycloak.name`: `Рабочий аккаунт`
- `keycloak.setting.realm`: `Адрес realm`
- `keycloak.guide.client`: `В админке Keycloak откройте realm компании, перейдите в раздел «Clients» и нажмите «Create client». Введите любой «Client ID», нажмите «Next» и включите «Client authentication»`
- `keycloak.guide.redirect`: `Нажмите «Next», введите {url} в поле «Valid redirect URIs» и нажмите «Save»`
- `keycloak.guide.secret`: `Скопируйте «Client ID» в поле «Идентификатор приложения», затем откройте вкладку «Credentials» и скопируйте «Client Secret» в поле «Секрет приложения»`
- `keycloak.guide.realm`: `Откройте «Realm settings», перейдите по ссылке «OpenID Endpoint Configuration» и скопируйте значение «issuer» в поле «Адрес realm»`

### 4. Включите модуль

Добавьте пакет на сайт:

```sh
composer require acme/keycloak:@dev
```

Запишите имя модуля в `.env`. Если в переменной уже есть другие модули, добавьте свой через запятую. Кнопки на сайте стоят в том же порядке:

```dotenv
LOGIN_MODULES=Keycloak
```

Откройте в админке «Настройки». В разделе «Интеграции», в группе «Сервис входа», выберите «Рабочий аккаунт». Пройдите шаги над полями, заполните поля, в поле «Активен» выберите «Включено» и сохраните.

Кнопка появится на странице входа и на странице регистрации. Тот, кто уже вошёл с паролем, может добавить сервис в профиле: кнопка «Подключить» находится на вкладке «Контакты», в блоке «Способы входа».

### Как сайт находит аккаунт

Допустим, Анна нажимает кнопку в первый раз.

- На сайте есть аккаунт с почтой Анны, и Keycloak эту почту подтвердил. Анна попадает в этот аккаунт. В следующий раз сайт узнает её по аккаунту Keycloak, даже если почта сменится
- На сайте есть аккаунт с почтой Анны, но Keycloak почту не подтвердил. Сайт не пускает Анну и просит войти с паролем и подключить сервис в профиле
- Аккаунта с почтой Анны на сайте нет. Если [посетители могут регистрироваться](users.ru.md#дайте-посетителям-регистрироваться), сайт создаёт аккаунт клиента с именем и подтверждённой почтой из Keycloak. Если не могут, сайт отказывает, как в предыдущем случае

С телефоном всё так же, как с почтой. Сайт принимает только российские номера.

Кнопкой могут пользоваться и администраторы. Создайте в разделе «Пользователи» пользователя с рабочей почтой и ролью «Администратор», и при первом входе Keycloak подключится к этому пользователю.

### 5. Напишите тест

Проверьте самое важное правило: почта, которую Keycloak не подтвердил, не должна стать подтверждённой на сайте. Тесту не нужен Keycloak, ответы он готовит сам. Создайте файл `modules/keycloak/tests/KeycloakLoginTest.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Keycloak\Tests;

use Acme\Keycloak\KeycloakLogin;
use AdzerCMS\Contracts\Login\Answer;
use AdzerCMS\Contracts\Login\Callback;
use AdzerCMS\Contracts\Login\Exchange;
use AdzerCMS\Contracts\Login\Redirects;
use AdzerCMS\Contracts\Module\Credentials;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class KeycloakLoginTest extends TestCase
{
    #[TestWith([true])]
    #[TestWith([false])]
    public function testEmailIsVerifiedOnlyWhenKeycloakSaysSo(bool $verified): void
    {
        $exchange = $this->createStub(Exchange::class);
        $exchange->method('post')->willReturn(new Answer(['id_token' => 'signed']));
        $exchange->method('claims')->willReturn(new Answer(['sub' => '42', 'email' => 'anna@company.example', 'email_verified' => $verified]));

        $profile = (new KeycloakLogin($this->createStub(Redirects::class)))->profile(
            new Credentials(['realm' => 'https://sso.company.example/realms/company', 'client_id' => 'site', 'client_secret' => 'secret']),
            new Callback('code', 'state', 'secret', 'https://site.example/login/keycloak/callback', []),
            $exchange,
        );

        self::assertSame(['42', 'anna@company.example', $verified], [$profile->id, $profile->email, $profile->emailVerified]);
    }
}
```

Расскажите сайту о тестах нового модуля, [как в первом модуле](../module-development.ru.md#9-напишите-тест), и запустите `vendor/bin/adzercms-check`. Команда назовёт пакеты, которые нужно добавить в `require` модуля: `symfony/translation` и `symfony/translation-contracts`.

### Если ваш сервис устроен по-другому

- Нет `id_token`. Запросите профиль с токеном доступа: `$exchange->get($address, ['Authorization' => 'Bearer '.$token->text('access_token')])`. Примеры — [Яндекс ID](../../packages/yandex-id/src/YandexIdService.php) и [VK ID](../../packages/vk-id/src/VkIdService.php)
- Сервис добавляет к адресу возврата свой параметр. Прочитайте его через `$callback->parameter('device_id')`, как это делает модуль VK ID
- Сервису нужны дополнительные параметры в адресе страницы входа. Передайте их в `Authorization` аргументом `parameters`
- Сервис не поддерживает PKCE. Передайте `pkce: false` и не отправляйте `code_verifier`. Если сервис возвращает `nonce` в `id_token`, передайте ещё `nonce: true` и сами сравните это поле с `$callback->secret`
- Сервис принимает запросы только с сертификатом. Добавьте в `credentials()` [поле типа `Type::Container`](data.ru.md#добавьте-настройки-других-типов), и `$exchange` будет отправлять сертификат с каждым запросом. Пример — [Сбер ID](../../packages/sber-id/src/SberIdService.php)
- Сервис проверяет паспорта людей, как это делают банки. Реализуйте `Attesting` вместо `LoginService`: методы те же, но другие модули узнают, что сервис подтвердил личность клиента
- Вы сами отказываете человеку, например уволенному сотруднику. Бросьте в `profile()` исключение `new LoginFailed(t('keycloak.dismissed'))`, и человек увидит этот текст на странице входа

## Заполните форму из аккаунта

Допустим, в модуле `Hours` есть страница, где посетитель записывается на визит и вводит имя и почту. Сотрудники нажмут кнопку, и оба поля заполнятся сами. Входить на сайт для этого не нужно.

Создайте файл `modules/hours/src/VisitorProfile.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours;

use Acme\Hours\Controller\VisitController;
use AdzerCMS\Contracts\Login\LoginListener;
use AdzerCMS\Contracts\Login\Profile;
use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Login\Authorizations;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final readonly class VisitorProfile implements LoginListener
{
    private const STATE = 'hours.visitor.state';
    private const PROFILE = 'hours.visitor.profile';

    public function __construct(private Authorizations $authorizations, private UrlGeneratorInterface $urls)
    {
    }

    public function ask(string $service, Request $request): string|Refusal
    {
        $address = $this->authorizations->authorize($service, $request);
        if (\is_string($address)) {
            $request->getSession()->set(self::STATE, $this->authorizations->state($request));
        }

        return $address;
    }

    public function entered(string $service, Profile $profile, Request $request): ?Response
    {
        $session = $request->getSession();
        if ($session->remove(self::STATE) !== $request->query->getString('state')) {
            return null;
        }
        $session->set(self::PROFILE, $profile);

        return new RedirectResponse($this->urls->generate(VisitController::PAGE));
    }

    public function of(Request $request): ?Profile
    {
        $profile = $request->getSession()->get(self::PROFILE);

        return $profile instanceof Profile ? $profile : null;
    }
}
```

- `ask()` возвращает адрес страницы входа сервиса или `Refusal` с причиной, если сервис выключен
- Сайт вызывает `entered()` каждый раз, когда человек возвращается из любого сервиса, ещё до входа на сайт. Если метод вернул ответ, сайт открывает его, и человек на сайт не входит. Если метод вернул `null`, вход идёт как обычно
- `state` свой у каждого перехода к сервису. По нему `entered()` отличает посетителя формы от того, кто входит на сайт

Создайте файл `modules/hours/src/Controller/VisitController.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours\Controller;

use Acme\Hours\VisitorProfile;
use AdzerCMS\Contracts\Refusal;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class VisitController extends AbstractController
{
    public const PAGE = 'hours_visit';

    #[Route('/hours/visit', name: self::PAGE, methods: ['GET'])]
    public function page(Request $request, VisitorProfile $visitor): Response
    {
        return $this->render('@Hours/visit.html.twig', ['profile' => $visitor->of($request)]);
    }

    #[Route('/hours/visit/fill', name: 'hours_visit_fill', methods: ['GET'])]
    public function fill(Request $request, VisitorProfile $visitor): Response
    {
        $address = $visitor->ask('keycloak', $request);
        if ($address instanceof Refusal) {
            $this->addFlash('error', $address->reason);

            return $this->redirectToRoute(self::PAGE);
        }

        return $this->redirect($address);
    }
}
```

`'keycloak'` — имя модуля входа строчными буквами. Чтобы показать кнопку для каждого включённого сервиса, возьмите список из `Authorizations::enabled()`: ключи в нём — такие имена, а у значений есть методы `name()` и `color()`.

Шаблон — `modules/hours/templates/visit.html.twig`:

```twig
{% extends '@Design/layout.html.twig' %}

{% block title %}{{ 'hours.visit.title'|trans }}{% endblock %}

{% block page %}
{% embed '@Theme/_section.html.twig' with {heading: 'hours.visit.title'|trans, level: 1} %}
    {% block content %}
        <p><a class="button secondary" href="{{ path('hours_visit_fill') }}">{{ 'hours.visit.fill'|trans }}</a></p>
        <form method="post">
            {{ csrf_field() }}
            <label>{{ 'hours.visit.name'|trans }}<input type="text" name="name" value="{{ profile.firstName ?? '' }}"></label>
            <label>{{ 'hours.visit.email'|trans }}<input type="email" name="email" value="{{ profile.email ?? '' }}"></label>
        </form>
    {% endblock %}
{% endembed %}
{% endblock %}
```

Добавьте тексты: `hours.visit.title` — `Запись на визит`, `hours.visit.fill` — `Заполнить из рабочего аккаунта`, `hours.visit.name` — `Имя`, `hours.visit.email` — `Почта`. Откройте `/hours/visit` и нажмите кнопку: после Keycloak вы увидите ту же страницу, но оба поля уже заполнены.

Если посетитель передумал и нажал в сервисе «Отмена», `entered()` не вызывается. Посетитель попадает на страницу входа с сообщением «Рабочий аккаунт не подтвердил вход».

## Откройте личный кабинет в мессенджере

Допустим, клиенты пишут боту вашей компании в мессенджере MAX. Они нажмут кнопку в чате, и личный кабинет откроется прямо там, без пароля. Для Telegram это делает модуль [`telegram-app`](../../packages/telegram-app/docs/guide.ru.md). Для MAX вы напишете модуль `acme/max-app` с названием `Личный кабинет в MAX`.

Когда клиент нажимает кнопку, мессенджер открывает страницу вашего сайта и передаёт строку с ID и именем клиента. Строка подписана токеном бота. Ваш модуль проверяет подпись и впускает клиента.

### 1. Опишите приложение

Создайте файл `modules/max-app/src/MaxApp.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\MaxApp;

use AdzerCMS\Contracts\Login\MiniApp;
use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Contracts\Setting\Type;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

final readonly class MaxApp implements MiniApp
{
    public const SERVICE = 'maxbot';
    public const TOKEN = 'token';

    public function service(): string
    {
        return self::SERVICE;
    }

    public function name(): TranslatableInterface
    {
        return t('maxapp.name');
    }

    public function credentials(): array
    {
        return [new Field(self::TOKEN, t('maxapp.setting.token'), Type::Secret, required: true)];
    }
}
```

- `service()` возвращает имя, под которым сайт запоминает, что клиент подключил MAX. Модуль `max-bot`, который отправляет уведомления, использует имя `maxbot`. Если имя то же, клиент, открывший личный кабинет, начинает получать и уведомления от бота
- `name()` — название в профиле, на вкладке «Контакты», в блоке «Способы входа». Там клиент может отключить MAX

### 2. Проверьте подпись

Создайте файл `modules/max-app/src/LaunchData.php`. Правила подписи описаны в [документации MAX](https://dev.max.ru/docs/webapps/validation):

```php
<?php

declare(strict_types=1);

namespace Acme\MaxApp;

use AdzerCMS\Contracts\Login\Answer;
use AdzerCMS\Contracts\Login\Profile;
use AdzerCMS\Core\Module\Switches;

use function Symfony\Component\Clock\now;

final readonly class LaunchData
{
    private const LIFETIME = 3600;

    public function __construct(private Switches $switches)
    {
    }

    public function profile(string $data): ?Profile
    {
        $app = $this->switches->first(MaxApp::class);
        parse_str($data, $fields);
        $fields = array_filter($fields, \is_string(...));
        if (null === $app || !$this->signed($fields, $app[1]->get(MaxApp::TOKEN))) {
            return null;
        }
        if ((int) ($fields['auth_date'] ?? 0) < now()->getTimestamp() - self::LIFETIME) {
            return null;
        }

        $user = new Answer((array) json_decode($fields['user'] ?? '', true));
        $id = $user->text('id');

        return null === $id ? null : new Profile(
            $id,
            firstName: $user->text('first_name'),
            lastName: $user->text('last_name'),
            account: trim($user->text('first_name').' '.$user->text('last_name')),
            picture: $user->text('photo_url'),
        );
    }

    /** @param array<array-key, string> $fields */
    private function signed(array $fields, string $token): bool
    {
        $signature = $fields['hash'] ?? '';
        unset($fields['hash']);
        ksort($fields, \SORT_STRING);
        $lines = array_map(static fn (int|string $name, string $value): string => $name.'='.$value, array_keys($fields), $fields);

        return hash_equals(hash_hmac('sha256', implode("\n", $lines), hash_hmac('sha256', $token, 'WebAppData', true)), $signature);
    }
}
```

- `Switches::first()` возвращает модуль с заполненными полями или `null`, пока модуль выключен
- Данные старше часа не принимаются. Без ограничения строка, которую кто-то однажды скопировал, открывала бы личный кабинет всегда

### 3. Впустите клиента

Создайте файл `modules/max-app/src/Controller/EntryController.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\MaxApp\Controller;

use Acme\MaxApp\LaunchData;
use Acme\MaxApp\MaxApp;
use AdzerCMS\Contracts\Login\Profile;
use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Login\ConnectedServices;
use AdzerCMS\Core\Repository\ConnectedServiceRepository;
use AdzerCMS\Core\Security\CsrfGuard;
use AdzerCMS\Core\Security\Entry;
use AdzerCMS\Core\Session\Embedded;
use AdzerCMS\Core\Ui\Entries;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

#[Route('/max-app')]
final class EntryController extends AbstractController
{
    public const PAGE = 'max_app';
    public const OPEN = 'max_app_open';
    private const PROFILE = 'max_app.profile';

    public function __construct(private readonly ConnectedServices $services)
    {
    }

    #[Route('', name: self::PAGE, methods: ['GET'])]
    public function page(): Response
    {
        return $this->render('@MaxApp/entry.html.twig', ['refused' => null]);
    }

    #[Route('', name: self::OPEN, defaults: [CsrfGuard::OWN => true], methods: ['POST'])]
    public function open(Request $request, LaunchData $data, ConnectedServiceRepository $connected, Security $security, Entry $entry, #[CurrentUser] ?User $user): Response
    {
        $profile = $data->profile($request->request->getString('data'));
        if (null === $profile || $request->getSchemeAndHttpHost() !== $request->headers->get('Origin')) {
            return $this->refused(t('maxapp.refused'));
        }

        if (null !== $user) {
            $security->logout(false);
        }
        Embedded::open($request, MaxApp::SERVICE);

        if (null === $connected->profile(MaxApp::SERVICE, $profile->id)) {
            $request->getSession()->set(self::PROFILE, $profile);

            return $this->redirectToRoute('max_app_connect');
        }

        $entered = $this->services->enter(MaxApp::SERVICE, $profile);

        return $entered instanceof User ? $entry->open($entered) : $this->refused($entered->reason);
    }

    #[Route('/connect', name: 'max_app_connect', methods: ['GET'])]
    #[IsGranted(Role::USER)]
    public function connect(Request $request, Entries $entries, #[CurrentUser] User $user): Response
    {
        $profile = $request->getSession()->remove(self::PROFILE);
        $refusal = $profile instanceof Profile ? $this->services->link($user, MaxApp::SERVICE, $profile) : null;
        if (null !== $refusal) {
            $this->addFlash('error', $refusal->reason);
        }

        return $this->redirect($entries->home());
    }

    private function refused(TranslatableInterface $reason): Response
    {
        return $this->render('@MaxApp/entry.html.twig', ['refused' => $reason], new Response(status: Response::HTTP_FORBIDDEN));
    }
}
```

- В первый раз сайт не знает, чей это аккаунт MAX. `connect()` открыт только тем, кто вошёл на сайт, поэтому клиент видит обычную страницу входа, входит или регистрируется, и `link()` подключает MAX к его аккаунту. После этого `open()` впускает клиента сразу
- `Embedded::open()` сообщает сайту, что страницы открыты внутри мессенджера. Сайт убирает «Выход» и выбор темы. В ваших шаблонах функция `embedded()` возвращает `true`
- Страницу открывает мессенджер, поэтому в форме нет токена сайта. `CsrfGuard::OWN` отключает проверку токена, а сравнение с `Origin` её заменяет: другие сайты отправить эту форму не могут
- `enter()` может и создать аккаунт одним нажатием, без пароля. Не вызывайте его для незнакомого профиля без вопроса: клиент, у которого уже есть аккаунт, получит второй. В модуле `telegram-app` для этого есть [страница с двумя кнопками](../../packages/telegram-app/templates/start.html.twig)

### 4. Передайте данные сайту

MAX передаёт данные в адресе после `#`, а эту часть браузер сайту не отправляет. Для неё в шаблоне `modules/max-app/templates/entry.html.twig` есть форма:

```twig
{% extends '@Theme/base.html.twig' %}

{% block title %}{{ 'maxapp.name'|trans }}{% endblock %}

{% block shell %}
{% if refused %}
<p class="flash flash-error">{{ refused|trans }}</p>
{% else %}
<form method="post" data-max-app><input type="hidden" name="data"></form>
<script type="module" src="{{ asset('bundles/maxapp/app.js') }}"></script>
{% endif %}
{% endblock %}
```

Скрипт `modules/max-app/public/app.js` заполняет форму и отправляет её:

```js
const form = document.querySelector('form[data-max-app]');
form.elements.data.value = new URLSearchParams(location.hash.slice(1)).get('WebAppData') ?? '';
form.submit();
```

В браузере MAX открывает сайт во фрейме, а по умолчанию сайт нельзя открыть во фреймах чужих сайтов. Разрешите это для MAX в файле `modules/max-app/src/MaxFrame.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\MaxApp;

use Acme\MaxApp\Controller\EntryController;
use AdzerCMS\Contracts\Ui\ContentSource;
use AdzerCMS\Core\Session\Embedded;
use Symfony\Component\HttpFoundation\Request;

final class MaxFrame implements ContentSource
{
    public function sources(Request $request): array
    {
        $entry = \in_array($request->attributes->get('_route'), [EntryController::PAGE, EntryController::OPEN], true);

        return $entry || Embedded::framed($request) ? [self::FRAME_ANCESTORS => ['https://web.max.ru']] : [];
    }
}
```

Если ваш мессенджер сообщает странице свои цвета, перекрасьте личный кабинет под них. Запишите `light` или `dark` в cookie `theme` и задайте [переменные цветов](page-elements.ru.md#свои-стили) в стиле тега `html`. Пример — [скрипт `telegram-app`](../../packages/telegram-app/public/app.js).

### 5. Включите модуль

Добавьте тексты: `maxapp.name` — `MAX`, `maxapp.setting.token` — `Токен бота`, `maxapp.refused` — `Откройте личный кабинет кнопкой в чате с ботом в MAX`. Запустите `vendor/bin/adzercms-check`, и команда назовёт пакеты для `require` модуля. Пакеты `adzercms/cabinet-implementation` и `adzercms/theme-implementation` добавьте сами: проверка не смотрит в шаблоны и не знает, что модулю нужен личный кабинет.

Затем подключите модуль:

1. Выполните `composer require acme/max-app:@dev` и добавьте `MaxApp` в `MODULES` в файле `.env`.
2. В настройках сайта откройте «Личный кабинет в MAX», вставьте токен бота, в поле «Активен» выберите «Включено» и сохраните.
3. На [платформе MAX для партнёров](https://business.max.ru/self) откройте настройки бота и вставьте адрес `https://<домен сайта>/max-app` в поле для ссылки на мини-приложение. Сайт должен работать по HTTPS.

Откройте чат с ботом и нажмите кнопку. Тест обходится без мессенджера и подписывает данные сам, `modules/max-app/tests/EntryTest.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\MaxApp\Tests;

use Acme\MaxApp\MaxApp;
use AdzerCMS\Core\Repository\ConnectedServiceRepository;
use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\SchemaTestCase;
use Symfony\Component\HttpFoundation\Response;

final class EntryTest extends SchemaTestCase
{
    use Accounts;
    use Configuration;

    private const TOKEN = 'bot-token';

    protected function setUp(): void
    {
        parent::setUp();
        $this->configure(['maxapp.enabled' => '1', 'maxapp.token' => self::TOKEN]);
    }

    public function testCustomerSignsInOnceAndThenTheAccountOpensAtOnce(): void
    {
        $customer = $this->record('+7 900 111-22-33');

        $this->launch(self::TOKEN);
        self::assertResponseRedirects('/max-app/connect');
        $this->client->loginUser($customer);
        $this->client->followRedirect();
        self::assertResponseRedirects('/cabinet');
        self::assertArrayHasKey(MaxApp::SERVICE, self::service(ConnectedServiceRepository::class)->of($customer));

        $this->client->getCookieJar()->clear();
        $this->launch(self::TOKEN);
        self::assertResponseRedirects('/cabinet');
    }

    public function testDataSignedByAnotherBotIsRefused(): void
    {
        $this->launch('another-token');

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    private function launch(string $token): void
    {
        $fields = ['auth_date' => (string) time(), 'user' => '{"id":42,"first_name":"Anna"}'];
        $lines = "auth_date={$fields['auth_date']}\nuser={$fields['user']}";
        $fields['hash'] = hash_hmac('sha256', $lines, hash_hmac('sha256', $token, 'WebAppData', true));

        $this->client->request('POST', '/max-app', ['data' => http_build_query($fields)], server: ['HTTP_ORIGIN' => 'http://localhost']);
    }
}
```

## Подключите одного бота Telegram к нескольким сайтам

Допустим, у компании в каждом городе свой сайт, а бот в Telegram один. Бот открывает только один адрес, поэтому он принадлежит главному сайту. Клиент переходит по ссылке `https://t.me/acme_bot?startapp=kazan`, Telegram открывает главный сайт, а главный сайт передаёт клиента сайту в Казани.

Установите [`telegram-app`](../../packages/telegram-app/docs/guide.ru.md) на все эти сайты и добавьте на каждый один и тот же класс, например `modules/hours/src/SharedBot.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours;

use AdzerCMS\Contracts\Login\Profile;
use AdzerCMS\Contracts\Login\ProfileReceiver;
use AdzerCMS\Contracts\Login\ProfileSender;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

use function Symfony\Component\Clock\now;

final readonly class SharedBot implements ProfileSender, ProfileReceiver
{
    private const BOT = 'https://t.me/acme_bot';
    private const SITES = ['kazan' => 'https://kazan.example', 'perm' => 'https://perm.example'];
    private const LIFETIME = 60;

    public function __construct(
        #[Autowire(env: 'SHARED_BOT_SECRET')]
        private string $secret,
        #[Autowire(env: 'default::SHARED_BOT_SITE')]
        private ?string $site,
        private CacheItemPoolInterface $cache,
    ) {
    }

    public function site(string $start): ?string
    {
        return self::SITES[$start] ?? null;
    }

    public function token(Profile $profile, string $address): string
    {
        return JWT::encode([
            'aud' => $address,
            'exp' => now()->getTimestamp() + self::LIFETIME,
            'jti' => bin2hex(random_bytes(16)),
            'profile' => $profile,
        ], $this->secret, 'HS256');
    }

    public function link(): ?string
    {
        return null === $this->site ? null : self::BOT.'?startapp='.$this->site;
    }

    public function profile(string $token, string $address): ?Profile
    {
        try {
            $sent = JWT::decode($token, new Key($this->secret, 'HS256'));
        } catch (\UnexpectedValueException|\DomainException) {
            return null;
        }

        $used = $this->cache->getItem('shared_bot.'.$sent->jti);
        if ($address !== $sent->aud || $used->isHit()) {
            return null;
        }
        $this->cache->save($used->set(true)->expiresAfter(2 * self::LIFETIME));

        return new Profile(...(array) $sent->profile);
    }
}
```

Главный сайт пользуется методами `ProfileSender`:

- `site()` получает слово после `startapp=` и возвращает адрес сайта. Если метод вернул `null`, главный сайт открывает свой личный кабинет
- `token()` упаковывает профиль клиента. `$address` — страница другого сайта, которая его получит

Сайт в городе пользуется методами `ProfileReceiver`:

- `profile()` распаковывает профиль. Токен действует только для своего адреса, одну минуту и один раз. Иначе любой, кому токен попал в руки, вошёл бы в аккаунт клиента
- `link()` возвращает ссылку на бота. Владелец сайта увидит её на странице настроек `telegram-app`, а ID бота там станет необязательным

Затем настройте сайты:

1. На каждом сайте добавьте в `.env` пустую строку `SHARED_BOT_SECRET=`, а в `.env.local` — такую же строку с секретом. Секрет — случайная строка не короче 32 символов, одинаковая на всех сайтах.
2. В файл `.env.local` сайта в Казани добавьте `SHARED_BOT_SITE=kazan`. На главном сайте этой строки нет.
3. В [@BotFather](https://t.me/BotFather) откройте настройки мини-приложения и выключите «Same-Origin Restriction». Иначе Telegram не отвечает страницам городских сайтов, и его кнопка «Назад» на них не работает.

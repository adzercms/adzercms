# Уведомления и боты

[English](notifications.md) | Русский

Это руководство для разработчиков модулей. Вы отправите клиентам и администраторам уведомление из своего модуля, доставите уведомления через нужный вам сервис, научите бота компании отвечать на сообщения и узнаете, из чего состоит модуль для ещё одного мессенджера.

Примеры продолжают модуль `Hours` из руководства [«Свой модуль»](../module-development.ru.md) и берут короткие дни из раздела [«Храните записи в своей таблице»](data.ru.md#храните-записи-в-своей-таблице).

## Отправьте уведомление

Администратор вносит короткие дни в список задолго до их наступления и потом забывает о них. Пусть сайт напоминает администраторам накануне, в полдень.

Вы пишете одно уведомление, а способ доставки каждому человеку выбирает сайт: бот в мессенджере, SMS или почта. Поэтому сначала настройте хотя бы один из них, например [почту](../installation.ru.md#первые-настройки).

### 1. Назовите событие

Создайте файл `modules/hours/src/HoursEvent.php` — перечень всех поводов, по которым ваш модуль пишет людям. Пока повод один:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours;

use AdzerCMS\Contracts\Notice\Event;

enum HoursEvent: string implements Event
{
    case ShortDay = 'hours.event.short_day';

    public function key(): string
    {
        return $this->value;
    }

    public function template(): string
    {
        return match ($this) {
            self::ShortDay => '@Hours/notice/short_day',
        };
    }

    public function awaited(): bool
    {
        return false;
    }
}
```

- `key()` возвращает имя события. Это же имя — ключ перевода: его текст администратор видит в журнале уведомлений
- `template()` возвращает путь к шаблонам без окончания имени файла
- `awaited()` возвращает `true`, если человек ждёт сообщение прямо сейчас, например только что оплатил заказ и ждёт чек. В разделе «Настройки», «Почта и уведомления» администратор может задать тихие часы. До их конца сайт откладывает уведомления, а ожидаемое отправляет сразу

### 2. Напишите шаблоны

Шаблонов два. Короткий текст для мессенджеров и SMS — `modules/hours/templates/notice/short_day.txt.twig`:

```twig
{{ 'hours.event.short_day'|trans }}. {{ 'hours.short_day.notice'|trans({day: day.day, hours: day.hours}) }}
```

Письмо — `modules/hours/templates/notice/short_day.html.twig`:

```twig
{% extends '@Core/notice/_layout.html.twig' %}
{% import '@Core/notice/_macros.html.twig' as mail %}

{% block title %}{{ 'hours.event.short_day'|trans }}{% endblock %}

{% block text %}
{{ 'hours.short_day.notice'|trans({day: day.day, hours: day.hours}) }}
{{ url('hours_admin_short_days') }}
{% endblock %}

{% block content %}
<p>{{ 'hours.short_day.notice'|trans({day: day.day, hours: day.hours}) }}</p>
{{ mail.button(url('hours_admin_short_days'), 'hours.short_day.title'|trans) }}
{% endblock %}
```

- `title` — заголовок письма, `content` — его содержимое, логотип и цвета сайта вокруг него добавит ядро, `text` — то же письмо без разметки для почтовых программ, которые не показывают HTML
- Тема письма — название сайта и заголовок. Другую тему задаёт блок `subject`
- То же уведомление человек видит в личном кабинете, в разделе «Уведомления»: ядро берёт для него блоки `title` и `content`. Что нужно только письму, например кнопку «Открыть кабинет» или строку о вложенном файле, поместите в блок `letter`
- `mail.button()` рисует кнопку. Ссылки создавайте через `url()`, а не `path()`: в письме ссылке нужен домен
- Оба шаблона получают ещё и переменную `user` — человека, которому идёт уведомление
- Сайт переводит тексты на язык, который этот человек выбрал в профиле

Добавьте в файлы перевода текст ключа `hours.event.short_day`: «Завтра короткий день».

### 3. Отправьте его

Напишите команду, которая запускается [по расписанию](data.ru.md#выполняйте-код-по-расписанию), `modules/hours/src/Command/RemindCommand.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours\Command;

use Acme\Hours\HoursEvent;
use Acme\Hours\Repository\ShortDayRepository;
use AdzerCMS\Contracts\Schedule\Scheduled;
use AdzerCMS\Core\Notice\Notifier;
use AdzerCMS\Core\Repository\UserRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

use function Symfony\Component\Clock\now;

#[AsCommand(name: 'hours:remind', description: 'Reminds the administrators that tomorrow is a short day')]
#[Scheduled('0 12 * * *')]
final class RemindCommand
{
    public function __construct(
        private readonly ShortDayRepository $days,
        private readonly UserRepository $users,
        private readonly Notifier $notifier,
    ) {
    }

    public function __invoke(OutputInterface $output): int
    {
        $day = $this->days->findOneBy(['day' => now()->modify('tomorrow')]);
        if (null !== $day) {
            $notices = $this->notifier->each($this->users->admins(), HoursEvent::ShortDay, ['day' => $day], 'hours '.$day->getId());
            $output->writeln(\sprintf('reminders: %d', \count($notices)));
        }

        return Command::SUCCESS;
    }
}
```

`each()` получает людей, событие, переменные для шаблонов и предмет уведомления — здесь слово `hours` и номер дня. Одно событие об одном предмете приходит человеку раз в сутки, даже если команда запустится дважды. Начинайте предмет с имени своего модуля.

Добавьте в админке завтрашний день в короткие и запустите `APP_ENV=dev bin/console hours:remind`. Команда ответит `reminders: 1`, а администратор получит письмо с темой «Завтра короткий день» после названия сайта. Запустите команду ещё раз, и она ответит `reminders: 0`.

Если включён модуль `mailing`, всё отправленное сайтом видно в разделе «Уведомления» на вкладке «Журнал»: кому ушло сообщение, его текст и причина, если сообщение не доставлено.

### 4. Проверьте тестом

Класс `Delivery` из ядра включает в тесте почту и перехватывает письма, `modules/hours/tests/RemindTest.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours\Tests;

use Acme\Hours\Entity\ShortDay;
use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\Delivery;
use AdzerCMS\Core\Tests\SchemaTestCase;

final class RemindTest extends SchemaTestCase
{
    use Accounts;
    use Configuration;
    use Delivery;

    public function testAdministratorIsRemindedOnceTheDayBefore(): void
    {
        self::mockTime('2026-12-30 12:00');
        $this->configure(self::MAIL);
        $this->admin()->setEmail('admin@company.example');
        $this->em->persist(new ShortDay(new \DateTimeImmutable('2026-12-31'), '10:00–15:00'));
        $this->em->flush();

        self::command('hours:remind')->execute([]);
        self::command('hours:remind')->execute([]);

        self::assertEmailCount(1);
        self::assertStringContainsString('December 31: 10:00–15:00', $this->letterText());
    }
}
```

## Выберите, кому отправить

Все методы ниже принадлежат классу `AdzerCMS\Core\Notice\Notifier`:

- `notify($user, $event, $context)` пишет одному человеку, например клиенту, заказ которого готов
- `each($users, $event, $context)` пишет нескольким людям. Всех администраторов возвращает `UserRepository::admins()`
- `message($user, $subject, $text)` отправляет текст, который набрал человек, например сообщение администратора клиенту. Событие и шаблоны не нужны
- `notifyMail($user, $event, $context, [new Attachment('act.pdf', 'application/pdf', $pdf)])` всегда отправляет письмо, здесь — с [документом PDF](pdf.ru.md): SMS и мессенджеры файлов не принимают. Шаблон `.txt.twig` этому методу не нужен
- `mail($address, $event, $context)` пишет на адрес почты, если у человека нет аккаунта на сайте, например гостю, который оформил заказ. Если аккаунт есть, передайте человека в `user`: письмо уйдёт на указанный адрес, а уведомление появится и в его кабинете. Если у сайта несколько адресов, передайте в `subject` запись, о которой письмо, здесь — заказ. Тогда письмо уйдёт на языке того адреса, где оформили заказ, и ссылки поведут туда же. Класс записи реализует `AdzerCMS\Core\Site\ZonedRecord`, а `getZone()` возвращает ключ адреса, для основного — `null`
- `contact($contact, $event, $context)` отправляет SMS на номер телефона или письмо на адрес почты — смотря что ввёл человек. Метод подходит для кодов подтверждения: он работает и в тихие часы, и если человек отключил SMS или почту в профиле

Что учесть при отправке:

- Отправляйте уведомление после сохранения записи. Если сохранить не удастся, отправленное сообщение уже не вернуть. Когда сайт сохраняет запись уже после вашего кода, [отложите сообщение](#сообщите-о-записи-которую-сайт-ещё-не-сохранил)
- Сайт отправляет сообщение сразу, и страница ждёт почтовый сервер или мессенджер. Если получателей сотни, пишите им из команды по расписанию, а не со страницы
- Последние аргументы `notify()`, `each()`, `notifyMail()` и `mail()` — `item`, предмет уведомления, и `window`, дата. Если передан только `item`, уведомление уходит раз в сутки. Чтобы отправить его один раз навсегда, передайте в `window` дату, которая не меняется, например дату заказа. Без `item` уведомление уходит каждый раз
- Код, пароль и ссылку, которая что-то открывает без входа, оборачивайте: `['code' => new Secret($code)]`, класс — `AdzerCMS\Core\Notice\Secret`. Человек получит код, в журнале вместо кода будут точки, в кабинете такого сообщения не будет, а тихие часы его не задержат
- Методы возвращают `Notice`, его `getStatus()` сообщает, отправлено ли сообщение. `null` означает, что сообщение никому не ушло: у человека нет подходящего контакта или он уже получил это уведомление. `each()` возвращает список таких объектов

Сайт перебирает способы доставки в таком порядке: боты, способы, которые добавили модули, SMS, почта. Он берёт первый, который настроен на сайте и подключён у человека. Если сервис отказал, сообщение уходит следующим способом. Ненужные способы человек отключает в разделе «Профиль», на вкладке «Уведомления». В кабинете уведомление появляется в любом случае, даже если отключены все способы.

### Сообщите о записи, которую сайт ещё не сохранил

Допустим, за опубликованный отзыв вы дарите клиенту код на подарок. Когда администратор нажимает «Опубликовать», сайт сначала вызывает [ваш метод, который слушает событие `Decided`](moderation.ru.md#узнайте-о-решении-в-другом-модуле), и только потом сохраняет отзыв вместе с подарком. Если сохранить не удастся, подарка не будет, а сообщение, отправленное из этого метода, его уже пообещало.

Передайте сообщение службе `AdzerCMS\Core\Notice\LateNotices`: сайт отправит его, когда подарок сохранён. Создайте `modules/hours/src/ReviewGift.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours;

use Acme\Hours\Entity\Gift;
use Acme\Hours\Entity\Review;
use AdzerCMS\Core\Moderation\Decided;
use AdzerCMS\Core\Moderation\Decision;
use AdzerCMS\Core\Notice\LateNotices;
use AdzerCMS\Core\Notice\Notifier;
use AdzerCMS\Core\Notice\Secret;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

final readonly class ReviewGift
{
    public function __construct(
        private EntityManagerInterface $em,
        private LateNotices $notices,
        private Notifier $notifier,
    ) {
    }

    #[AsEventListener]
    public function give(Decided $decided): void
    {
        $review = $decided->subject;
        if (!$review instanceof Review || Decision::Published !== $review->getDecision()) {
            return;
        }

        $customer = $review->getAuthor();
        if (null !== $this->em->getRepository(Gift::class)->findOneBy(['customer' => $customer])) {
            return;
        }

        $gift = new Gift($customer, bin2hex(random_bytes(4)));
        $this->em->persist($gift);
        $this->notices->about([$gift], function (array $gifts): void {
            $this->notifier->notify($gifts[0]->getCustomer(), HoursEvent::Gift, ['code' => new Secret($gifts[0]->getCode())]);
        });
    }
}
```

`Gift` — таблица вашего модуля с клиентом и кодом, сделанная так же, как [таблица коротких дней](data.ru.md#храните-записи-в-своей-таблице). `HoursEvent::Gift` — ещё одно событие с двумя шаблонами, как в шагах 1 и 2 выше.

- Первый аргумент `about()` — список записей, которые ваш метод только что создал, все одного класса. Второй — функция, которая отправляет сообщение
- Сайт вызывает функцию, когда администратор уже видит следующую страницу, поэтому почтовый сервер никто не ждёт. Если событие произошло в команде, функция сработает по её завершении
- Функция получает те же записи, заново прочитанные из базы данных. Если ни одна не сохранилась, сайт функцию не вызывает
- Не передавайте запись, которая существовала до события. Она останется в базе, даже если её изменение не сохранилось, и сообщение всё равно уйдёт
- Так же поступайте с [событиями заказа](../../packages/shop/docs/extending.ru.md#события-заказа) и с событием `AdzerCMS\Balance\BalanceCrediting`: оно приходит, когда платёж пополняет баланс
- Если тест вызывает этот метод, не открывая страниц, вызовите следом `self::service(LateNotices::class)->release()`, и сообщения уйдут

## Отправляйте рекламу

В короткие дни компания даёт всем скидку 20%. Пусть сайт расскажет об этом клиентам накануне.

Сообщение о скидке — реклама, а письма и сообщения с рекламой можно присылать только тем, кто на неё согласился. Остальные увидят скидку только в личном кабинете, в разделе «Уведомления». Согласие сайт спрашивает сам: в форме регистрации, в форме заказа магазина и в разделе «Профиль», на вкладке «Уведомления». Вашему модулю остаётся сказать, что он будет присылать и какие сообщения — реклама.

### 1. Скажите, что вы будете присылать

Создайте файл `modules/hours/src/ShortDayOffers.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours;

use AdzerCMS\Contracts\Notice\Advertiser;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

final class ShortDayOffers implements Advertiser
{
    public function advertises(): TranslatableInterface
    {
        return t('hours.advertises');
    }
}
```

Добавьте в файлы перевода текст ключа `hours.advertises`: «скидки в короткие дни». Откройте страницу регистрации — в форме появилась отметка: «Получать рекламные сообщения: скидки в короткие дни. Отметка — согласие на использование моих контактов для них». Если рекламу присылают несколько модулей, отметка всё равно одна, и в ней перечислены тексты всех модулей.

Если администратор может отключить скидки в настройках вашего модуля, возвращайте `null`, пока они отключены. Иначе сайт будет спрашивать у людей согласие, которое никому не нужно.

### 2. Отметьте событие как рекламу

В файле `modules/hours/src/HoursEvent.php` замените интерфейс `Event` на `Advertising`:

```php
use AdzerCMS\Contracts\Notice\Advertising;
```

```php
enum HoursEvent: string implements Advertising
```

Добавьте событие, путь к его шаблонам и ещё один метод:

```php
case Discount = 'hours.event.discount';
```

```php
self::Discount => '@Hours/notice/discount',
```

```php
public function advertising(): bool
{
    return self::Discount === $this;
}
```

Метод возвращает `true` для событий, о которых сайт пишет только согласившимся. Напоминание администраторам — не реклама, поэтому его по-прежнему получат все.

Добавьте текст ключа `hours.event.discount`, «Завтра скидка 20%», и напишите два шаблона, `discount.txt.twig` и `discount.html.twig`, так же, как [для напоминания](#2-напишите-шаблоны). Ссылку для отказа в них не вставляйте: «Отказаться от рекламы» сайт сам добавляет в каждое такое сообщение, а почтовая программа показывает рядом с письмом свою кнопку.

### 3. Сообщите всем клиентам

Создайте файл `modules/hours/src/Command/AdvertiseCommand.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours\Command;

use Acme\Hours\HoursEvent;
use Acme\Hours\Repository\ShortDayRepository;
use AdzerCMS\Contracts\Schedule\Scheduled;
use AdzerCMS\Core\Account\AdvertisingConsent;
use AdzerCMS\Core\Account\ContactKind;
use AdzerCMS\Core\Entity\Notice;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Notice\Notifier;
use AdzerCMS\Core\Notice\Rounds;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

use function Symfony\Component\Clock\now;

#[AsCommand(name: 'hours:advertise', description: 'Tells the customers about the discount of a short day')]
#[Scheduled('0 12-20 * * *')]
final class AdvertiseCommand
{
    public function __construct(
        private readonly ShortDayRepository $days,
        private readonly AdvertisingConsent $consent,
        private readonly Rounds $rounds,
        private readonly Notifier $notifier,
    ) {
    }

    public function __invoke(OutputInterface $output): int
    {
        $counts = $this->rounds->each($this->consent->addressees(...), $this->tell(...));
        if (null !== $counts) {
            $output->writeln(\sprintf('sent: %d, failed: %d', $counts['sent'], $counts['failed']));
        }

        return Command::SUCCESS;
    }

    /**
     * @param list<User> $customers
     *
     * @return list<Notice>|null
     */
    private function tell(array $customers): ?array
    {
        $day = $this->days->findOneBy(['day' => now()->modify('tomorrow')]);

        return null === $day
            ? null
            : $this->notifier->each($customers, HoursEvent::Discount, ['day' => $day], 'hours '.$day->getId(), besides: ContactKind::Phone);
    }
}
```

- `addressees()` возвращает номера всех клиентов, которые могут войти на сайт. `each()` кладёт уведомление в личный кабинет каждому, а пишет только тем, кто согласился на рекламу и с тех пор от неё не отказался
- `Rounds` берёт этих клиентов группами по 50 и вызывает `tell()` для каждой группы, поэтому команде хватает памяти, даже если клиентов тысячи
- Загружайте короткий день внутри `tell()`, а не до рассылки. После каждой группы `Rounds` очищает всё, что было загружено из базы данных, и запись, загруженная раньше, больше не работает
- Когда `tell()` возвращает `null`, рассылка останавливается. Здесь это значит, что завтра не короткий день или что администратор удалил его, пока сообщения уходили
- В тихие часы рассылка не начинается, а если они наступили посреди неё — останавливается. Поэтому команда запускается каждый час с 12:00 до 20:00: следующий запуск напишет оставшимся клиентам. Остальные второго сообщения не получат, потому что `each()` принимает предмет уведомления — слово `hours` и номер дня
- `besides: ContactKind::Phone` исключает SMS, и компания не платит за каждое сообщение. Клиент, который указал только телефон и не подключил бота, увидит скидку только в личном кабинете. Уберите этот аргумент, если хотите отправлять и SMS

Включите в своём профиле «Получать рекламные сообщения», добавьте завтрашний день в короткие и запустите `APP_ENV=dev bin/console hours:advertise`. Команда ответит `sent: 1, failed: 0`. Запустите её ещё раз, и она ответит `sent: 0, failed: 0`. Число на вашем аватаре выросло на один: скидка появилась в разделе «Уведомления».

### 4. Проверьте рекламу тестом

От рекламы клиент отказывается в личном кабинете. На сайте без кабинета ссылка для отказа никуда бы не вела, поэтому рекламу такой сайт не отправляет совсем. Остальному модулю кабинет не нужен. Добавьте его для тестов и объясните владельцу сайта, зачем он, в файле `modules/hours/composer.json`:

```json
"require-dev": {
    "adzercms/cabinet": "^1.0"
},
"suggest": {
    "adzercms/cabinet": "customers agree to news about discounts and refuse them; without it nobody gets them"
},
```

Выполните `composer update acme/hours` и напишите `modules/hours/tests/AdvertiseTest.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours\Tests;

use Acme\Hours\Entity\ShortDay;
use AdzerCMS\Core\Account\ConsentKind;
use AdzerCMS\Core\Account\Consents;
use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\Delivery;
use AdzerCMS\Core\Tests\SchemaTestCase;

final class AdvertiseTest extends SchemaTestCase
{
    use Accounts;
    use Configuration;
    use Delivery;

    public function testOnlyTheCustomerWhoAgreedLearnsAboutTheDiscountOnce(): void
    {
        self::mockTime('2026-12-30 12:00');
        $this->configure(self::MAIL);
        $this->record('79991112233', 'anna@company.example');
        $agreed = $this->record('79991112244', 'boris@company.example');
        self::service(Consents::class)->accept($agreed, ConsentKind::Advertising, 'discounts on short days');
        $this->em->persist(new ShortDay(new \DateTimeImmutable('2026-12-31'), '10:00–15:00'));
        $this->em->flush();

        self::command('hours:advertise')->execute([]);
        self::command('hours:advertise')->execute([]);

        self::assertEmailCount(1);
        self::assertEmailAddressContains($this->letter(), 'To', 'boris@company.example');
        self::assertStringContainsString('Unsubscribe from advertising', $this->letterText());
    }
}
```

`record()` создаёт клиента с телефоном и адресом почты, а `accept()` делает то же, что отметка в форме. Анна не согласилась, и письма ей нет. Борису приходит одно письмо, хотя команда запускалась дважды.

## Доставляйте уведомления через другой сервис

Какой интерфейс реализовать, зависит от сервиса:

- компания, которая отправляет SMS, — [`SmsGateway`](services.ru.md#отправляйте-sms-через-другую-компанию)
- мессенджер, в котором людям пишет бот, — [`BotGateway`](#подключите-бота-другого-мессенджера)
- всё остальное, например приложение для push-сообщений или рабочий чат компании, — `Channel`, о нём этот раздел

Допустим, клиенты хотят получать уведомления в [ntfy](https://ntfy.sh). Это бесплатное приложение для телефона, а его сервер можно поставить и у себя. Человек подписывается в приложении на адрес, и всё, что отправлено на этот адрес, появляется на телефоне.

### 1. Создайте модуль

Создайте модуль `acme/ntfy` из шаблона, как [первый модуль](../module-development.ru.md#1-создайте-модуль-из-шаблона), и назовите его «Уведомления ntfy». От обычного такой модуль не отличается: `kind()` остаётся прежним, а имя модуля добавляется в `MODULES`.

### 2. Напишите класс, который доставляет сообщения

Создайте файл `modules/ntfy/src/NtfyChannel.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Ntfy;

use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Contracts\Setting\Owner;
use AdzerCMS\Contracts\Setting\Type;
use AdzerCMS\Core\Notice\Channel;
use AdzerCMS\Core\Notice\Letter;
use AdzerCMS\Core\Notice\Undelivered;
use AdzerCMS\Core\Repository\ConnectedServiceRepository;
use AdzerCMS\Core\Setting\Settings;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

final readonly class NtfyChannel implements Channel, Owner
{
    public const KEY = 'ntfy';
    private const SERVER = 'ntfy.server';

    public function __construct(
        private Settings $settings,
        private HttpClientInterface $http,
        private ConnectedServiceRepository $connected,
    ) {
    }

    public function settingFields(): array
    {
        return [new Field(self::SERVER, t('ntfy.setting.server'), Type::Url)];
    }

    public function server(): string
    {
        return rtrim($this->settings->get(self::SERVER), '/');
    }

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): TranslatableInterface
    {
        return t('ntfy.name');
    }

    public function ready(): bool
    {
        return '' !== $this->server();
    }

    public function missing(): TranslatableInterface
    {
        return t('ntfy.missing');
    }

    public function markup(): bool
    {
        return false;
    }

    public function recipients(array $users): array
    {
        $topics = $this->ready() ? $this->connected->profiles(self::KEY, $users) : [];
        $recipients = [];
        foreach ($users as $at => $user) {
            $topic = $topics[(int) $user->getId()] ?? null;
            if (null !== $topic) {
                $recipients[$at] = $topic;
            }
        }

        return $recipients;
    }

    public function send(string $recipient, Letter $letter, ?int $notice = null): void
    {
        try {
            $status = $this->http->request('POST', $this->server(), [
                'json' => ['topic' => $recipient, 'message' => $letter->text],
                'max_duration' => 15,
            ])->getStatusCode();
        } catch (TransportExceptionInterface $failure) {
            throw new Undelivered($failure->getMessage(), previous: $failure);
        }

        if (200 !== $status) {
            throw new Undelivered(\sprintf('ntfy answered with code %d', $status));
        }
    }
}
```

- `key()` возвращает имя, под которым сайт запоминает, что человек отключил такие уведомления. Потом это имя не меняйте
- `label()` — название на вкладке «Уведомления» в профиле и в журнале
- `ready()` возвращает `false`, пока администратор не заполнил настройки. Тогда вкладка «Уведомления» этот способ не предлагает
- `missing()` подсказывает человеку, который не подключил приложение, что сделать. Этот текст — ссылка на вкладку «Контакты», куда вы поставите кнопку
- `markup()` возвращает `true`, если сервис показывает HTML. Тогда в `Letter` приходят тема, HTML и файлы письма, а при `false` — только короткий текст из шаблона `.txt.twig`
- `recipients()` получает список людей и возвращает адреса тех, кому можно написать, под теми же номерами, что в списке. Сайт вызывает метод и тогда, когда `ready()` возвращает `false`, поэтому проверяйте настройки и здесь. Рассылка передаёт сотни людей сразу: читайте адреса одним запросом, как это делает `profiles()`
- `send()` отправляет одно сообщение. Если сервис его не принял, бросьте `Undelivered` с причиной: причина попадёт в журнал, а сообщение уйдёт следующим способом. `$notice` — номер сообщения в журнале, если он нужен сервису

Своя таблица для адресов не нужна: подключённые сервисы ядро хранит в `ConnectedService`, по одному адресу каждого сервиса на человека.

### 3. Дайте человеку подключить приложение

Поставьте кнопку в профиль, на вкладку «Контакты», `modules/ntfy/src/NtfyConnection.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Ntfy;

use AdzerCMS\Contracts\Ui\Fragment;
use AdzerCMS\Core\Repository\ConnectedServiceRepository;

final readonly class NtfyConnection implements Fragment
{
    public function __construct(private NtfyChannel $channel, private ConnectedServiceRepository $connected)
    {
    }

    public function place(): string
    {
        return self::CABINET_PROFILE;
    }

    public function fragment(?int $subject): ?array
    {
        if (!$this->channel->ready()) {
            return null;
        }

        $connection = $this->connected->findOneBy(['service' => NtfyChannel::KEY, 'user' => $subject]);

        return ['template' => '@Ntfy/_connection.html.twig', 'context' => [
            'address' => null === $connection ? null : $this->channel->server().'/'.$connection->getProfile(),
        ]];
    }
}
```

Шаблон — `modules/ntfy/templates/_connection.html.twig`:

```twig
<div class="section">
    <div class="section-head">
        <h3>{{ 'ntfy.name'|trans }}</h3>
    </div>
    {% if address %}
        <p>{{ 'ntfy.subscribe'|trans }} <a href="{{ address }}">{{ address }}</a></p>
    {% endif %}
    <form method="post" action="{{ path(address ? 'ntfy_disconnect' : 'ntfy_connect') }}">
        {{ csrf_field() }}{{ back_field() }}
        <button type="submit" class="secondary">{{ (address ? 'core.action.disconnect' : 'core.action.connect')|trans }}</button>
    </form>
</div>
```

Кнопка вызывает контроллер, `modules/ntfy/src/Controller/ConnectionController.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Ntfy\Controller;

use Acme\Ntfy\NtfyChannel;
use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Entity\ConnectedService;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Repository\ConnectedServiceRepository;
use AdzerCMS\Core\Ui\Back;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/ntfy')]
#[IsGranted(Role::USER)]
final class ConnectionController extends AbstractController
{
    public function __construct(
        private readonly ConnectedServiceRepository $connected,
        private readonly EntityManagerInterface $em,
    ) {
    }

    #[Route('/connect', name: 'ntfy_connect', methods: ['POST'])]
    public function connect(#[CurrentUser] User $user, Request $request): Response
    {
        if (!isset($this->connected->of($user)[NtfyChannel::KEY])) {
            $this->em->persist(new ConnectedService($user, NtfyChannel::KEY, bin2hex(random_bytes(16)), null));
            $this->em->flush();
        }

        return $this->redirect(Back::of($request, '/'));
    }

    #[Route('/disconnect', name: 'ntfy_disconnect', methods: ['POST'])]
    public function disconnect(#[CurrentUser] User $user, Request $request): Response
    {
        $connection = $this->connected->of($user)[NtfyChannel::KEY] ?? null;
        if (null !== $connection) {
            $this->em->remove($connection);
            $this->em->flush();
        }

        return $this->redirect(Back::of($request, '/'));
    }
}
```

Сообщения на адресе ntfy прочитает любой, кто этот адрес знает. Поэтому адрес случайный, а не составлен из телефона или номера клиента. `Back::of()` возвращает человека на страницу, где он нажал кнопку.

### 4. Попробуйте

Добавьте тексты: `ntfy.name` — «Приложение ntfy», `ntfy.missing` — «подключите приложение ntfy», `ntfy.setting.server` — «Адрес сервера ntfy», `ntfy.subscribe` — «Подпишитесь на этот адрес в приложении ntfy:». Запустите `vendor/bin/adzercms-check`, проверка назовёт пакеты, которые нужно добавить в `require`.

1. В настройках сайта откройте «Уведомления ntfy» и введите `https://ntfy.sh` или адрес своего сервера.
2. Откройте «Профиль», вкладку «Контакты», и нажмите «Подключить» под заголовком «Приложение ntfy». Появится адрес для подписки.
3. Подпишитесь на него в приложении.
4. Удалите завтрашний день из коротких, добавьте его снова и запустите `hours:remind`. Напоминание придёт на телефон, письма не будет.

В тесте вместо сервера отвечает `HttpAnswers`, `modules/ntfy/tests/NtfyChannelTest.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Ntfy\Tests;

use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Notice\Notifier;
use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\Browser;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\Delivery;
use AdzerCMS\Core\Tests\HttpAnswers;
use AdzerCMS\Core\Tests\SchemaTestCase;
use Symfony\Component\HttpClient\Response\JsonMockResponse;

final class NtfyChannelTest extends SchemaTestCase
{
    use Accounts;
    use Browser;
    use Configuration;
    use Delivery;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->configure(['ntfy.server' => 'https://ntfy.example'] + self::MAIL);
        $this->customer = $this->record('79991112233', 'anna@company.example');
        $this->client->loginUser($this->customer);
        $this->post('/ntfy/connect');
    }

    public function testNotificationGoesToTheApp(): void
    {
        $answer = new JsonMockResponse(['id' => 'message']);

        $this->notify($answer);

        self::assertSame('https://ntfy.example/', $answer->getRequestUrl());
        self::assertStringContainsString('"message":"Your order is ready"', $answer->getRequestOptions()['body']);
        self::assertEmailCount(0);
    }

    public function testNotificationTheServerRefusedGoesByEmail(): void
    {
        $this->notify(new JsonMockResponse([], ['http_code' => 429]));

        self::assertSame('Your order is ready', $this->letterText());
    }

    private function notify(JsonMockResponse $answer): void
    {
        self::service(HttpAnswers::class)->respond($answer);
        self::service(Notifier::class)->message($this->customer, 'Order', 'Your order is ready');
    }
}
```

## Отвечайте на сообщения боту

Допустим, у компании есть бот в MAX. Он присылает уведомления, но люди пишут ему и сами. Пусть на слово «часы» бот отвечает часами работы, `modules/hours/src/HoursBot.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours;

use AdzerCMS\Contracts\Notice\BotListener;
use AdzerCMS\Contracts\Notice\Incoming;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

final readonly class HoursBot implements BotListener
{
    private const WORDS = ['hours', 'часы'];

    public function __construct(private HoursSettings $settings)
    {
    }

    public function heard(string $bot, string $service, Incoming $message): ?TranslatableInterface
    {
        return \in_array(mb_strtolower(trim($message->text)), self::WORDS, true)
            ? t('hours.bot.answer', ['lines' => implode("\n", $this->settings->lines())])
            : null;
    }
}
```

Добавьте ключ `hours.bot.answer` с текстом «Мы работаем:» и `{lines}` на следующей строке.

Сайт вызывает `heard()` на каждое сообщение боту. Верните ответ или `null`, если сообщение не для вашего модуля: тогда сайт спросит следующий модуль. Первый ответ уходит человеку, и остальные модули сайт уже не спрашивает. Поэтому не отвечайте на сообщения, которых не поняли, иначе другие модули их не получат.

- `$bot` — имя модуля бота в нижнем регистре, например `maxbot`
- `$message->text` — текст, `$message->sender` — ID человека в мессенджере, `$message->account` — его имя там, если оно известно
- Клиента, который пишет, найдёт `ConnectedServiceRepository::profile($service, $message->sender)?->getUser()`. Вызов вернёт `null`, если человек ещё не подключил бота в профиле. Заказы и другие личные данные такому человеку не показывайте
- Клиент получает ответ на языке, который выбрал в профиле, человек без аккаунта — на языке сайта

Сообщения приходят только от ботов, которые передают их сайту. `max-bot` передаёт: когда администратор сохраняет в настройках токен бота, сайт просит MAX присылать сообщения на свой адрес, и этот адрес должен работать по HTTPS. `telegram-bot` только отправляет уведомления, от него ваш модуль ничего не получит.

Ответы можно проверить и без мессенджера, `modules/hours/tests/HoursBotTest.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours\Tests;

use Acme\Hours\HoursBot;
use AdzerCMS\Contracts\Notice\Incoming;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\SchemaTestCase;

final class HoursBotTest extends SchemaTestCase
{
    use Configuration;

    public function testBotTellsHoursAndLeavesOtherMessagesToOtherModules(): void
    {
        $this->configure(['hours.lines' => 'Mon–Fri 10:00–20:00']);
        $bot = self::service(HoursBot::class);

        $answer = $bot->heard('maxbot', 'maxbot', new Incoming(' Hours ', '42', null));

        self::assertSame("We are open:\nMon–Fri 10:00–20:00", self::phrase($answer ?? self::fail('the bot is silent')));
        self::assertNull($bot->heard('maxbot', 'maxbot', new Incoming('Hello', '42', null)));
    }
}
```

## Подключите бота другого мессенджера

Если модуля для вашего мессенджера нет, напишите его так же, как [модуль SMS](services.ru.md#отправляйте-sms-через-другую-компанию), с такими отличиями: `kind()` возвращает `CoreKind::Bot`, в `provide` указан `adzercms/bot-implementation`, а имя модуля добавляется в `BOT_MODULES`. Название мессенджера — текст ключа из имени модуля и `name`, например `maxbot.name`.

Класс реализует `AdzerCMS\Contracts\Notice\BotGateway`:

- `credentials()` перечисляет поля для ключей бота. Константа `TOKEN` — имя поля для токена
- `service()` возвращает имя, под которым сайт запоминает, кто подключил мессенджер. Если на сайте есть и [модуль входа](sign-in.ru.md#добавьте-кнопку-входа) через этот мессенджер, верните имя того модуля в нижнем регистре: все, кто вошёл через мессенджер, будут получать уведомления, не подключая бота
- `send()` отправляет человеку текст по его ID в мессенджере. Если мессенджер отказал, бросьте `BotFailed` с причиной

Этого хватит, если люди входят на сайт через мессенджер: так устроен [`telegram-bot`](../../packages/telegram-bot/src). Без такого входа сайту нужно узнать, кто пишет боту. Для этого вместо `BotGateway` реализуйте `AdzerCMS\Contracts\Notice\BotEvents`, как [`max-bot`](../../packages/max-bot/src). Клиент нажимает «Подключить» в профиле, мессенджер открывает бота, бот получает код, и по этому коду сайт находит клиента. Интерфейс добавляет такие методы:

- `startLink()` возвращает ссылку, которая открывает бота и передаёт ему код. Если такой ссылки нет, бросьте `BotFailed`: сайт покажет код, и клиент отправит его боту сам
- `origin()` возвращает адрес сайта, на который ведёт ссылка, например `https://max.ru`. Без него браузер не даст кнопке открыть ссылку
- `subscribe()` просит мессенджер присылать сообщения на адрес `$url` вместе с `$secret`. Сайт вызывает метод, когда администратор сохраняет настройки, а потом каждые 15 минут, поэтому сначала проверьте, не присылает ли мессенджер их уже
- `authentic()` проверяет, что запрос пришёл от мессенджера, то есть содержит тот же `$secret`. На остальные запросы сайт отвечает кодом 403
- `incoming()` достаёт из запроса текст и отправителя и возвращает `Incoming` или `null`, если это не сообщение

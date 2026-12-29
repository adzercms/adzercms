# Пользователи

[English](users.md) | Русский

Инструкция по регистрации посетителей, переносу клиентов из другой системы и ограничениям для администратора: как он создаёт пользователей и может ли устанавливать модули. Нужны знание PHP и Symfony и модуль `Hours` из инструкции [«Свой модуль»](../module-development.ru.md).

## Дайте посетителям регистрироваться

На новом сайте пользователей создаёт только администратор. Он может разрешить посетителям регистрироваться: «Регистрация пользователей» в «Настройки» → «Общие». Если без регистрации ваш модуль бесполезен, он открывает её сам, и эта настройка исчезает. Чтобы клиенты сами заводили [личный кабинет с часами работы](admin-and-account.ru.md#добавьте-страницу-в-личный-кабинет), создайте файл `modules/hours/src/HoursPolicy.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Account\AccountPolicy;
use AdzerCMS\Core\Entity\User;

final class HoursPolicy implements AccountPolicy
{
    public function registration(): bool
    {
        return true;
    }

    public function registered(User $user): void
    {
    }

    public function deletion(): bool
    {
        return true;
    }

    public function deletionRefusal(User $user): ?Refusal
    {
        return null;
    }

    public function removalRefusals(User ...$users): array
    {
        return [];
    }

    public function archived(User $user): void
    {
    }

    public function changed(User $user): void
    {
    }

    public function removing(User $user): ?Refusal
    {
        return null;
    }
}
```

На странице входа появилась ссылка «Зарегистрироваться». Посетитель вводит телефон или почту, и сайт отправляет туда ссылку для входа. Поэтому на сайте должна быть настроена [почта](../installation.ru.md#первые-настройки) или модуль SMS, иначе посетитель увидит, что регистрация недоступна. Если на сайте есть [сервисы входа](sign-in.ru.md), их кнопки тоже создают аккаунты.

С помощью остальных методов модуль участвует в жизни аккаунта:

- `registered()` вызывается, когда посетитель зарегистрировался любым способом. Например, здесь можно создать клиенту карту лояльности. Когда пользователя создаёт администратор, метод не вызывается
- `deletion()` возвращает `true`, если клиенты могут удалять свои аккаунты. В профиле, на вкладке «Безопасность», появляется блок «Удаление записи»
- `deletionRefusal()` возвращает причину, по которой этот клиент сейчас не может удалить аккаунт, например недоставленный заказ. Клиент увидит эту причину. `null` разрешает удаление
- `removalRefusals()` возвращает причины, по которым администратор не может удалить этих пользователей: массив `Refusal`, ключ — id пользователя. Список пользователей спрашивает сразу обо всей странице, поэтому находите ответ одним запросом к базе. У такого пользователя в меню вместо «Удалить пользователя» стоит «В архив»
- `archived()` вызывается, когда администратор отправил пользователя в архив, `changed()` — после любого изменения состояния
- `removing()` вызывается перед тем, как администратор удалит пользователя навсегда. Здесь удалите записи своего модуля об этом пользователе и верните `null`. Если что-то сейчас удалить нельзя, например другой сервер не отвечает, верните причину: администратор увидит её, пользователь останется, а следующая попытка вызовет метод снова. То, что уже удалили другие модули, не вернётся, поэтому классу, который может отказать, дайте атрибут `#[AsTaggedItem(priority: 10)]`: его вызовут раньше остальных

Если такой класс есть у нескольких модулей, для открытия регистрации хватит одного `true`, а для запрета удаления — одного отказа.

## Создавайте пользователей из кода

Выгрузите клиентов из другой программы в файл: телефон, почта, фамилия и имя:

```text
+7 900 111-22-33,anna@company.example,Lebedeva,Anna
8 900 444-55-66,boris@company.example,Orlov,Boris
12345,wrong,,
+7 900 111-22-33,,Copy,Anna
```

Напишите команду, которая перенесёт их на сайт, `modules/hours/src/Command/CustomersCommand.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours\Command;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Account\Contacts;
use AdzerCMS\Core\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

#[AsCommand(name: 'hours:customers', description: 'Creates customers from a CSV file: phone, email, last name, first name')]
final class CustomersCommand
{
    public function __construct(
        private readonly Contacts $contacts,
        private readonly EntityManagerInterface $em,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function __invoke(OutputInterface $output, #[Argument('Path to the file')] string $file): int
    {
        foreach (file($file, \FILE_IGNORE_NEW_LINES) ?: [] as $line => $row) {
            [$phone, $email, $lastName, $firstName] = str_getcsv($row, escape: '') + ['', '', '', ''];
            $user = new User();
            $contacts = $this->contacts->free(['phone' => (string) $phone, 'email' => (string) $email], $user);
            if ($contacts instanceof Refusal) {
                $output->writeln(\sprintf('line %d: %s', $line + 1, $contacts->reason->trans($this->translator)));
                continue;
            }

            $user->setPhone($contacts['phone'])->setEmail($contacts['email'])->setName($lastName, $firstName, null);
            $this->em->persist($user);
            $this->em->flush();
        }

        return Command::SUCCESS;
    }
}
```

Запустите её. Анна и Борис станут пользователями, а про две другие строки команда скажет, что в них не так:

```sh
bin/console hours:customers customers.csv
```

```text
line 3: Phone is malformed
line 4: Phone is taken by user #2
```

- `Contacts::free()` проверяет контакты и приводит их к одному виду: и `+7 900 111-22-33`, и `8 900 111-22-33` станут `79001112233`. По этому виду сайт находит людей при входе. Если контакт неверный или принадлежит другому пользователю, метод возвращает `Refusal`. Сайт принимает только российские номера
- Чтобы изменить контакты пользователя, который уже есть, передайте его вторым аргументом. Его собственные телефон и почта не считаются занятыми
- `Contacts::forms()` делает то же, но не ищет других пользователей. Этот метод подходит для формы, которая отправляет контакты в другую систему
- Новый пользователь — клиент без пароля. Клиент задаст пароль по ссылке «Забыли пароль?» или войдёт через [сервис, который подтвердил ту же почту](sign-in.ru.md#как-сайт-находит-аккаунт)
- Для администратора добавьте `setRole(Role::Admin)`, перечисление — `AdzerCMS\Core\Account\Role`

Если клиенты регистрируются в форме вашего модуля, вместо `new User()` вызовите `AdzerCMS\Core\Account\Registration::open($phone, $email)`. Этот метод ещё записывает, что клиент принял условия, и вызывает `registered()` всех модулей. Для переноса он не подходит: эти клиенты на вашем сайте ничего не принимали.

## Создавайте пользователей на других сайтах

Пример: у компании в каждом городе свой сайт, а администратор работает на главном. Когда администратор нажимает «+ Пользователь», форма должна предложить выбор города, а пользователь — появиться на сайте этого города. Создайте файл `modules/hours/src/Branches.php`. Адреса придуманы для примера:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours;

use AdzerCMS\Contracts\Account\Newcomer;
use AdzerCMS\Contracts\Account\UserPlaces;
use AdzerCMS\Contracts\Refusal;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

final readonly class Branches implements UserPlaces
{
    private const SITES = ['kazan' => 'https://kazan.example', 'perm' => 'https://perm.example'];

    public function __construct(
        private HttpClientInterface $http,
        #[Autowire(env: 'BRANCH_TOKEN')]
        private string $token,
    ) {
    }

    public function label(): TranslatableInterface
    {
        return t('hours.branch.label');
    }

    public function places(): array
    {
        return ['kazan' => 'Kazan', 'perm' => 'Perm'];
    }

    public function create(string $place, Newcomer $newcomer): ?Refusal
    {
        try {
            $status = $this->http->request('POST', self::SITES[$place].'/api/customers', [
                'auth_bearer' => $this->token,
                'json' => $newcomer,
                'max_duration' => 15,
            ])->getStatusCode();
        } catch (TransportExceptionInterface) {
            return new Refusal(t('hours.branch.silent'));
        }

        return $status < 300 ? null : new Refusal(t('hours.branch.refused'));
    }
}
```

Добавьте тексты: `hours.branch.label` — `Филиал`, `hours.branch.silent` — `Сайт филиала не отвечает`, `hours.branch.refused` — `Сайт филиала не создал клиента`. Добавьте в `.env` пустую строку `BRANCH_TOKEN=`, а в `.env.local` — такую же строку с токеном: этот файл в git не попадает.

- `label()` — название нового поля в форме, `places()` — список для него. Первым в списке стоит «Этот сайт»
- `create()` получает ключ выбранного места и `Newcomer`: имя, телефон, почту и пароль из формы. Ваш сайт проверил только вид контактов и длину пароля. Свободны ли контакты, проверяет другой сайт
- Если `create()` вернул `Refusal`, администратор увидит причину, а форма останется заполненной. `null` означает, что пользователь создан
- В списке вашего сайта этот пользователь не появится. Заметки, роль и состояние другому сайту не передаются
- Добавить такой список может только один модуль сайта

## Запретите создавать пользователей вручную

Если все сотрудники приходят [с рабочим аккаунтом](sign-in.ru.md#добавьте-кнопку-входа) и вручную создавать пользователей никто не должен, добавьте в модуль `acme/keycloak` класс `modules/keycloak/src/EmployeesOnly.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Keycloak;

use AdzerCMS\Contracts\Account\UserCreation;

final class EmployeesOnly implements UserCreation
{
    public function here(): bool
    {
        return false;
    }
}
```

Из раздела «Пользователи» исчезнет кнопка «+ Пользователь». Если на сайте есть список [других сайтов](#создавайте-пользователей-на-других-сайтах), кнопка останется, но пункта «Этот сайт» в списке уже не будет. Ваш код по-прежнему может создавать пользователей.

## Защитите форму от спама

Вошедший клиент может за 10 минут 5 раз отправить обращение или вопрос о товаре и 30 раз — ответ в обращении или отзыв. Дальше сайт отвечает «Слишком много отправок. Повторите позже». Если клиенты что-то пишут и в форме вашего модуля, получите в конструкторе `AdzerCMS\Core\Ui\PublicForm` и вызовите его до сохранения:

```php
$refusal = $this->form->written('pigeon', $user);
```

`null` означает, что текст можно сохранять. Иначе покажите причину отказа `reason` и оставьте в форме то, что клиент набрал. Первый аргумент — любое имя формы: у каждой формы свой счёт.

Сообщения в чате клиенты отправляют много раз подряд. Для такой формы вместо `written()` вызовите `series()`: он разрешает 30 отправок. Администратора оба метода не ограничивают. Для формы, которую посетители отправляют без входа, есть [проверка с капчей](services.ru.md#добавьте-капчу).

## Выберите роль нового пользователя

Поле «Роль» со значениями «Пользователь» и «Администратор» есть в форме пользователя, только когда клиенту есть чем заняться на сайте: хотя бы один модуль добавляет [страницу в личный кабинет](admin-and-account.ru.md#добавьте-страницу-в-личный-кабинет). Без таких модулей поля нет, и каждый пользователь, которого создаёт администратор, — тоже администратор.

## Запретите устанавливать модули

Пример: студия сопровождает сайт клиента. Клиент работает в админке, но модули устанавливает и удаляет только студия. Создайте файл `modules/hours/src/StudioOnly.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Hours;

use AdzerCMS\Contracts\Module\ModuleManagement;
use AdzerCMS\Core\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;

final readonly class StudioOnly implements ModuleManagement
{
    public function __construct(private Security $security)
    {
    }

    public function allowed(): bool
    {
        $user = $this->security->getUser();

        return $user instanceof User && 'support@studio.example' === $user->getEmail();
    }
}
```

Сайт спрашивает `allowed()` на каждой странице. У всех, кроме вашего пользователя, исчезнет раздел «Расширения» и страница его настроек, а их адреса будут вести на главную личного кабинета. Из консоли модули устанавливаются как прежде.

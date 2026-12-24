# Продавайте на OPOTOPO то, что есть в модуле

[English](opotopo.md) | Русский

Это руководство для разработчиков модулей. Оно пригодится, если в вашем модуле есть товары или услуги с ценами и владелец сайта хочет продавать их ещё и на площадке [OPOTOPO](https://opotopo.com). Вы напишете один класс, и каждая позиция модуля получит объявление на OPOTOPO. Раз в час сайт отправляет изменения: новая цена появляется в объявлении, а объявление позиции, которую сняли с продажи, уходит в архив. Если нужно быстрее, прочитайте раздел [«Если час — это слишком долго»](#если-час--это-слишком-долго).

Покупатели заказывают и платят на OPOTOPO, там же продавец обрабатывает заказы. Если о заказах должен знать и ваш модуль, прочитайте раздел [«Если модулю нужно знать о заказах»](#если-модулю-нужно-знать-о-заказах).

В примере модуль `acme/rent` компании, которая сдаёт инструмент в прокат. У его сущности `Tool` есть название, описание, цена за сутки, мощность в ваттах, фото и отметка, что инструмент доступен. Как сделать такую сущность, написано в разделе [«Храните записи в своей таблице»](data.ru.md#храните-записи-в-своей-таблице).

## 1. Установите модуль для OPOTOPO

```sh
composer require adzercms/opotopo
```

В файле `.env` добавьте `Opotopo` в `MODULES`:

```dotenv
MODULES=Rent,Opotopo
```

В файле `modules/rent/composer.json` добавьте строку в `require` и выполните `composer update acme/rent`:

```json
"adzercms/opotopo": "^1.0",
```

В своих таблицах модуль помнит, что уже отправил. Создайте их:

```sh
APP_ENV=dev bin/console doctrine:migrations:migrate
```

## 2. Выберите категорию

Каждое объявление на OPOTOPO лежит в категории. Найдите ID своей по слову из названия, например для электроинструмента:

```sh
curl -s https://api.opotopo.com/rest/v1/catalog/public/categories | jq -r '.. | objects | select(.id and .offerTypes) | "\(.id) \(.name) / \(.nameEn): \(.offerTypes | join(", "))"' | grep -i 'power tools'
```

```text
00000000-0000-0000-0013-000000000032 Электроинструмент / Power tools: PRODUCT, RENT, RFQ
```

После двоеточия перечислены виды предложений, которые принимает категория: `PRODUCT` — продажа, `RENT` — аренда, `SERVICE` — услуга. Если вашего вида там нет, поищите другую категорию.

Покупатели отбирают объявления по характеристикам. Посмотрите, какие есть у категории:

```sh
curl -s https://api.opotopo.com/rest/v1/catalog/public/categories/00000000-0000-0000-0013-000000000032/attributes | jq -r '.[] | "\(.attributeKey): \(.attributeName) / \(.attributeNameEn), \(.attributeType)"'
```

```text
kind: Вид инструмента / Tool kind, SELECT
powerSource: Питание / Power source, SELECT
power: Мощность / Power, NUMBER
…
```

Вам понадобятся ключи, то есть слова до двоеточия. В примере отправляется только `power`.

## 3. Перечислите позиции

Создайте файл `modules/rent/src/RentListings.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Rent;

use Acme\Rent\Repository\ToolRepository;
use AdzerCMS\Opotopo\Catalog;
use AdzerCMS\Opotopo\Records;

final readonly class RentListings implements Catalog
{
    private const POWER_TOOLS = '00000000-0000-0000-0013-000000000032';

    public function __construct(private ToolRepository $tools, private Records $records)
    {
    }

    public function name(): string
    {
        return 'rent';
    }

    public function mapping(): array
    {
        return [
            'category' => 'category',
            'fields' => [
                'sku' => 'number',
                'title' => 'name',
                'description' => 'description',
                'offerType' => 'offer',
                'price' => 'price',
                'priceUnit' => 'unit',
            ],
            'attributes' => ['power' => 'power'],
            'images' => ['cover' => 'photo'],
        ];
    }

    public function records(): iterable
    {
        foreach ($this->tools->findBy(['active' => true]) as $tool) {
            yield $this->records->record((string) $tool->getId(), [
                'number' => 'rent-'.$tool->getId(),
                'name' => $tool->getName(),
                'description' => $tool->getDescription(),
                'price' => $tool->getPrice(),
                'power' => $tool->getPower(),
                'photo' => $tool->getPhoto(),
                'category' => self::POWER_TOOLS,
                'offer' => 'RENT',
                'unit' => 'DAY',
            ]);
        }
    }
}
```

`name()` возвращает имя перечня. Если на OPOTOPO отправляют позиции несколько модулей, у каждого своё имя. С параметром `--catalog=rent` команда из шага 4 отправит только этот перечень.

`records()` возвращает всё, что продаётся сейчас, а не только изменения. Если час назад инструмент в перечне был, а теперь его нет, сайт отправит объявление в архив. Методу `record()` нужны два аргумента:

- Ключ позиции, до 190 символов. По ключу сайт помнит, какое объявление относится к какому инструменту, поэтому ключ инструмента не должен меняться никогда. Подойдёт ID из базы
- Значения позиции под именами, которые вы придумываете сами

`mapping()` сообщает, какое значение попадёт в какую часть объявления. Слева часть объявления, справа имя значения. Справа всегда имя, а не само значение. Поэтому категория, `RENT` и `DAY` тоже записаны среди значений позиции, хотя у всех инструментов они одинаковые.

Что указать в каждой части:

- `sku` — номер позиции, до 64 символов. По номеру OPOTOPO находит объявление, поэтому он не должен повторяться среди всех объявлений продавца. С приставкой `rent-` номера инструментов не совпадут с номерами других товаров
- `title` — название, до 200 символов
- `description` — описание, обычный текст или Markdown. HTML площадка не принимает
- `offerType` — вид предложения из шага 2. Если его не указать, OPOTOPO посчитает позицию товаром на продажу
- `price` — цена в рублях, например `700.00`
- `priceUnit` — за что эта цена. Для аренды подходят `HOUR`, `DAY`, `WEEK` и `MONTH`, для услуги `HOUR`, `DAY`, `PROJECT` и `PIECE`, для товара `PIECE`, `SET`, `KG`, `METER` и другие единицы. Для аренды указывайте единицу всегда, иначе OPOTOPO покажет 700 рублей за час, а не за сутки
- `attributes` — характеристики. Для типа `SELECT` отправляйте значение из списка OPOTOPO, например `HAMMER_DRILL` или `Перфоратор`. Если характеристики с таким ключом у категории нет, OPOTOPO пропустит её и об ошибке не сообщит
- `images` — фотографии: `cover` первая, `gallery` остальные, списком. Фото задаётся адресом, который начинается с `https://`, или путём в каталоге файлов сайта, например `rent/drill.jpg`. Как принять фото от администратора, написано в разделе [«Файлы»](page-elements.ru.md#файлы)

Если значение равно `null` или пустой строке, в объявлении останется то, что было раньше. Например, администратор стёр описание инструмента, а покупатели по-прежнему видят старое.

## 4. Проверьте в песочнице

У OPOTOPO есть песочница: вы видите в ней объявления, а покупатели нет.

1. На OPOTOPO откройте вкладку [«Ключи»](https://opotopo.com/profile/developers?tab=keys) и нажмите «+ API-ключ». Отметьте разрешение «Правка объявлений», в поле «Вид ключа» выберите «Песочница» и скопируйте ключ
2. В админке сайта откройте «Настройки», затем «OPOTOPO», введите ключ и сохраните. «Публикация объявлений» пусть остаётся выключенной, для проверки хватит черновиков
3. Отправьте позиции:

   ```sh
   APP_ENV=dev bin/console adzercms:opotopo
   ```

   ```text
   created 2, updated 0, unchanged 0, archived 0
   ```

4. На вкладке «Ключи» нажмите «Открыть песочницу» и посмотрите черновики в разделе «Объявления». Проверьте цену, единицу, характеристики и фото

Теперь измените цену одного инструмента, отметьте другой недоступным и выполните команду ещё раз. Она ответит `created 0, updated 1, unchanged 0, archived 1`.

Когда всё верно, замените ключ песочницы обычным и включите настройку «Публикация объявлений». Сайт отправит все позиции заново, уже в настоящий аккаунт. Новые объявления OPOTOPO проверяет и только потом показывает покупателям.

На сервере эту команду раз в час выполняет [планировщик](../installation.ru.md#планировщик).

## Если OPOTOPO отклоняет позицию

Команда выводит имя перечня, номер позиции и причину. С модулем `support` причина попадёт и в ежедневный список дел для операторов. Через час сайт отправит позицию снова, и так до тех пор, пока OPOTOPO её не примет.

```text
refused rent rent-2: VALIDATION_ERROR {"photos":"PHOTO_REQUIRED"}
```

- `"photos":"PHOTO_REQUIRED"` — товары и аренду OPOTOPO не публикует без фото. Новое объявление остаётся черновиком
- `"address":"ADDRESS_REQUIRED"` — OPOTOPO показывает покупателям, где находится вещь, а в аккаунте продавца нет адреса. Продавец добавляет его на вкладке [«Адреса»](https://opotopo.com/profile/settings?tab=addresses). Если продаёт организация, OPOTOPO сначала берёт адрес организации
- `"description":"WRONG_TYPE:markdownSubset"` — в описании есть HTML. Уберите теги методом `Opotopo\SellerApi\Catalog\Text::plain()` и добавьте `"opotopo/seller-api": "^1.5"` в `require` модуля
- `FILE_NOT_FOUND` — такого фото в каталоге файлов нет. Путь указан в сообщении
- `CATEGORY_OFFER_TYPE_NOT_SUPPORTED` — категория не принимает такой вид предложения, вернитесь к шагу 2
- `ATTRIBUTE_INVALID_TYPE` — у характеристики нет такого значения, её ключ указан в сообщении. Значения, которые знает категория, перечислены по адресу `https://api.opotopo.com/rest/v1/catalog/public/categories/<категория>/attributes/<ключ>/values`

`OPOTOPO unavailable: 401 Unauthorized` означает, что ключ неверный или отозван. Сайт ничего не отправил.

## 5. Напишите тест

Тесту не нужны ни ключ, ни OPOTOPO: вместо площадки отвечает трейт `Marketplace` из модуля `opotopo`. Подскажите сайту, где его искать: добавьте строку в `autoload-dev` файла `composer.json` сайта и выполните `composer dump-autoload`:

```json
"AdzerCMS\\Opotopo\\Tests\\": "vendor/adzercms/opotopo/tests/",
```

Создайте файл `modules/rent/tests/RentListingsTest.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\Rent\Tests;

use Acme\Rent\Entity\Tool;
use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\Opotopo\Tests\Marketplace;

final class RentListingsTest extends SchemaTestCase
{
    use Marketplace;

    public function testToolBecomesListingAndIsArchivedOnceWithdrawn(): void
    {
        $this->connect();
        $drill = new Tool('Hammer drill', 'Drills concrete', '700.00', 830);
        $this->em->persist($drill);
        $this->em->flush();

        self::command('adzercms:opotopo')->execute([]);

        self::assertEquals([[
            'sku' => 'rent-'.$drill->getId(),
            'title' => 'Hammer drill',
            'description' => 'Drills concrete',
            'offerType' => 'RENT',
            'price' => 700,
            'priceUnit' => 'DAY',
            'categoryId' => '00000000-0000-0000-0013-000000000032',
            'attributes' => ['power' => '830'],
        ]], $this->synced[0]['body']['items']);

        $drill->withdraw();
        $this->em->flush();
        self::command('adzercms:opotopo')->execute([]);

        self::assertCount(1, $this->archived);
    }
}
```

- `connect()` сохраняет ключ в настройках и включает ответы трейта
- `$this->synced` хранит запросы с позициями, в `body` лежит то, что отправил сайт
- `$this->archived` хранит объявления, которые сейчас в архиве

Трейт принимает любую позицию. Он не подскажет, что категория неверная или не хватает фото, поэтому новый модуль проверьте и в песочнице.

## Если у позиций разные категории

Если вы знаете категорию каждой позиции, укажите её ID среди значений этой позиции: у дрели одна категория, у лестницы другая.

Если категории придумывает администратор, модуль не может знать их ID. Тогда отправляйте названия. В `mapping()` вместо `'category' => 'category'` напишите `'shop_category' => 'category'`, а в `records()` передайте список названий от верхней категории к нижней, например `['Прокат', 'Перфораторы']`.

Сначала OPOTOPO не знает вашей категории и отклоняет её позиции: `"category":"SHOP_CATEGORY_UNMAPPED:Прокат > Перфораторы"`. Продавец открывает в разделе «Объявления» вкладку [«Источники»](https://opotopo.com/profile/ads?tab=feeds) и в блоке «Категории вашего каталога» выбирает для вашей категории подходящую на OPOTOPO. В течение часа сайт отправит позиции снова, и OPOTOPO их примет. Для каждой категории продавец делает это один раз.

## Что ещё бывает в объявлении

Имена для `mapping()` перечислены в файле [`Catalog.php`](../../packages/opotopo/src/Catalog.php), каждое описано в [руководстве клиента на PHP](https://opotopo.com/knowledge/developers/klient-na-php). Скорее всего, сначала понадобятся эти:

- `variants` — несколько предложений в одном объявлении. Например, перфоратор стоит 700 рублей, а с набором буров 900. Если варианты у всех позиций одинаковые, перечислите их: `[['name' => 'Только перфоратор', 'price' => 'price'], ['name' => 'С набором буров', 'price' => 'price_with_bits']]`. Если у каждой позиции варианты свои, положите в её значения список из `record()` и напишите `['each' => 'variants', 'name' => 'name', 'price' => 'price']`
- `parcel` — вес упаковки в граммах и размеры в сантиметрах, если товар доставляет OPOTOPO
- `quantity` в `fields` — сколько у вас таких товаров. Если не указать, OPOTOPO покажет один

Готовый пример — [`packages/extensions/src/ExtensionsListings.php`](../../packages/extensions/src/ExtensionsListings.php). С его помощью модуль `extensions` продаёт модули для AdzerCMS.

## Если час — это слишком долго

Допустим, единственный перфоратор забрали в прокат. Вы отметили его недоступным, но изменения сайт отправляет раз в час, и покупатели на OPOTOPO всё ещё могут его заказать. Модуль может подсказать сайту, какой инструмент изменился, и тогда изменение уйдёт в течение минуты.

1. Добавьте строку в `require` файла `modules/rent/composer.json` и выполните `composer update acme/rent`:

   ```json
   "opotopo/seller-api": "^2.2",
   ```

2. В файле `RentListings.php` импортируйте `Opotopo\SellerApi\Catalog\KeyedCatalogSource` и добавьте его к интерфейсам класса. В этом интерфейсе один метод, `recordsOf()`. Он получает ключи изменившихся инструментов и возвращает те из них, что сейчас в продаже. Если инструмента в ответе нет, сайт отправит его объявление в архив. Цикл здесь тот же, что в `records()`, поэтому вынесите его в отдельный метод `listed()`:

   ```php
   final readonly class RentListings implements Catalog, KeyedCatalogSource
   ```

   ```php
   public function records(): iterable
   {
       return $this->listed(['active' => true]);
   }

   public function recordsOf(array $keys): iterable
   {
       return $this->listed(['active' => true, 'id' => $keys]);
   }

   /** @param array<string, mixed> $conditions */
   private function listed(array $conditions): iterable
   {
       foreach ($this->tools->findBy($conditions) as $tool) {
   ```

3. Назовите инструмент там, где модуль его сохраняет. Сервис `AdzerCMS\Opotopo\Changes` приходит через конструктор:

   ```php
   $this->em->flush();
   $this->changes->note('rent', [(string) $tool->getId()]);
   ```

   `note()` принимает имя перечня из `name()` и ключи, которые вы передаёте в `record()`. Вызывайте его после `flush()`: иначе сайт может прочитать инструмент раньше, чем изменение попадёт в базу, и отправит старые значения. Если инструмент сохраняется в транзакции, вызывайте `note()` в ней же.

На сервере [планировщик](../installation.ru.md#планировщик) каждую минуту проверяет, не назвали ли модули изменившиеся позиции. Чтобы отправить их сразу, выполните `bin/console adzercms:opotopo-changes`. Ежечасная команда по-прежнему сверяет все позиции: если где-то вы забыли назвать инструмент, изменение всё равно дойдёт до OPOTOPO, только позже.

Товары модуля `shop` уже отправляются так. Если ваш модуль меняет их цену или остаток, прочитайте [руководство по расширению магазина](../../packages/shop/docs/extending.ru.md#когда-меняется-цена-или-остаток).

## Если модулю нужно знать о заказах

Допустим, модуль считает, сколько товара осталось, и проданное на OPOTOPO нужно вычитать из остатка. Напишите класс с интерфейсом [`OrderListener`](../../packages/opotopo/src/Order/OrderListener.php). Сайт вызывает его методы, как только на OPOTOPO что-то произошло:

- `changed()` вызывается, когда покупатель оплатил заказ, после каждой смены статуса заказа и после возврата покупки. Метод получает заказ. Его `status` — `PENDING`, пока продавец не передал товар, `RECEIVED`, когда товар у покупателя, и `CANCELLED`, если заказ отменён. В `items` перечислены товары: `sku` — артикул, который модуль указал в `records()`, `quantity` — сколько купили, `returnedQuantity` — сколько из них вернули, `id` — номер покупки. Если покупку вернули целиком, в `revokedAt` стоит время возврата
- `fulfillment()` вызывается, когда покупатель вернул покупку: OPOTOPO сообщает сайту только номер покупки. Найдите заказ с этой покупкой и верните `id` заказа, с ним сайт вызовет `changed()`. Если покупка не ваша, верните `null`

Сайт может вызвать `changed()` дважды для одного заказа в одном и том же статусе. Для каждого заказа сохраняйте его `id`, номера покупок и то, что вы по ним сделали, иначе второй вызов вычтет товар ещё раз. Метод получает и заказы на товары других модулей, поэтому пропускайте чужие `sku`.

Ключу администратора понадобятся ещё два разрешения: «Заказы и продажи» и «Уведомления о событиях». Страница настроек модуля `opotopo` назовёт их, как только ваш класс появится на сайте. В течение часа после сохранения ключа сайт сам подпишется на заказы. Если ключу не хватает разрешения, об этом скажет та же страница.

Если во время заказа сайт не работал, ваш класс получит заказ в течение часа после того, как сайт снова заработает. Чтобы получить заказ сразу, выполните `bin/console adzercms:opotopo-events`.

Допустим, у заказа есть страница в админке вашего модуля, и администратору удобнее передать товар в доставку прямо там, а не в аккаунте OPOTOPO. Получите через конструктор сервис [`Fulfillments`](../../packages/opotopo/src/Order/Fulfillments.php) и вызовите `fragment()` с `id` заказа. Метод вернёт массив, в нём `template` — шаблон, `context` — данные для него. Передайте этот массив странице как `opotopo` и вставьте шаблон:

```twig
{% if opotopo %}{% include opotopo.template with opotopo.context only %}{% endif %}
```

На странице появятся статус заказа на OPOTOPO и кнопки: передать в доставку, выдать по коду покупателя, отменить, открыть этикетку и накладную. Когда администратор нажмёт кнопку, сайт вызовет `changed()` с новым статусом. Если ваш класс не нашёл в заказе своих товаров, `fragment()` вернёт `null`.

Трейт `Marketplace` отвечает и за заказы, примеры — [тест событий](../../packages/opotopo/tests/EventsTest.php) и [тест кнопок](../../packages/opotopo/tests/FulfillmentsTest.php).

## Если модуль может работать без OPOTOPO

Сдавать инструмент в прокат можно и без площадки. Если не хотите, чтобы каждый сайт с вашим модулем включал `Opotopo`, перенесите `adzercms/opotopo` из `require` в `require-dev` для тестов и добавьте в `suggest`:

```json
"require-dev": {
    "adzercms/opotopo": "^1.0"
},
"suggest": {
    "adzercms/opotopo": "the tools go to OPOTOPO as listings"
},
```

На сайте без этого пакета нет интерфейса `Catalog`, и загрузить `RentListings` сайт не сможет. В файле `modules/rent/src/RentBundle.php` добавьте `'../src/RentListings.php'` в список `exclude()` и регистрируйте этот класс как службу, только если интерфейс есть:

```php
use AdzerCMS\Opotopo\Catalog;
```

```php
if (interface_exists(Catalog::class)) {
    $container->services()->set(RentListings::class)->autowire()->autoconfigure();
}
```

Если владелец выключит ваш модуль, сайт в течение часа отправит его объявления в архив. Если выключить сам `opotopo`, объявления останутся на OPOTOPO как есть: отправить их в архив уже некому, это делает продавец вручную.

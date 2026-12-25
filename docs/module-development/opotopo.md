# Sell what your module offers on OPOTOPO

English | [Русский](opotopo.ru.md)

Instructions for selling the goods and services of a module on the [OPOTOPO](https://opotopo.com/en) marketplace. You need to know PHP and Symfony and have a module that has items with prices.

You'll write one class, and every item of the module will get a listing on OPOTOPO. Once an hour the site sends the changes: a new price appears in the listing, and the listing of an item that is no longer on sale goes to the archive. If you need it faster, see [If an hour is too long to wait](#if-an-hour-is-too-long-to-wait).

People order and pay on OPOTOPO, and the seller handles the orders there. If your module has to know about the orders too, see [If the module has to know about orders](#if-the-module-has-to-know-about-orders).

The example is the `acme/rent` module of a company that rents out tools. Its `Tool` entity has a name, a description, a price per day, the power in watts, a photo and a mark that the tool is available. To make such an entity, see [Keep records in your own table](data.md#keep-records-in-your-own-table).

## 1. Install the module for OPOTOPO

```sh
composer require adzercms/opotopo
```

In the `.env` file add `Opotopo` to `MODULES`:

```dotenv
MODULES=Rent,Opotopo
```

In `modules/rent/composer.json`, add a line to `require` and run `composer update acme/rent`:

```json
"adzercms/opotopo": "^1.0",
```

The module remembers in its tables what it has already sent. Create them:

```sh
APP_ENV=dev bin/console doctrine:migrations:migrate
```

## 2. Choose a category

Every listing is in a category of OPOTOPO. Find the ID of yours by a word from its name, for example for power tools:

```sh
curl -s https://api.opotopo.com/rest/v1/catalog/public/categories | jq -r '.. | objects | select(.id and .offerTypes) | "\(.id) \(.name) / \(.nameEn): \(.offerTypes | join(", "))"' | grep -i 'power tools'
```

```text
00000000-0000-0000-0013-000000000032 Электроинструмент / Power tools: PRODUCT, RENT, RFQ
```

After the colon are the kinds of offers the category takes: `PRODUCT` is a sale, `RENT` is a rental, `SERVICE` is a service. If yours isn't there, look for another category.

Buyers filter listings by characteristics. See which ones the category has:

```sh
curl -s https://api.opotopo.com/rest/v1/catalog/public/categories/00000000-0000-0000-0013-000000000032/attributes | jq -r '.[] | "\(.attributeKey): \(.attributeName) / \(.attributeNameEn), \(.attributeType)"'
```

```text
kind: Вид инструмента / Tool kind, SELECT
powerSource: Питание / Power source, SELECT
power: Мощность / Power, NUMBER
…
```

You'll need the keys, the words before the colon. The example sends only `power`.

## 3. List the items

Create `modules/rent/src/RentListings.php`:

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

`name()` returns the name of the list. If several modules send their items to OPOTOPO, each has its own name. With the `--catalog=rent` option, the command from step 4 sends only this list.

`records()` returns everything that is on sale now, not only what has changed. If a tool was in the list an hour ago and isn't there now, the site archives its listing. `record()` takes two arguments:

- The key of the item, up to 190 characters. The site remembers by it which listing belongs to which tool, so the key of a tool must never change. The ID from the database is a good key
- The values of the item under names you make up yourself

`mapping()` tells which value goes to which part of the listing. The part is on the left, the name of the value is on the right. There is always a name on the right, not the value itself. That's why the category, `RENT` and `DAY` are among the values of the item, even though they are the same for all tools.

What goes into the parts:

- `sku`: the number of the item, up to 64 characters. OPOTOPO finds the listing by this number, so it must be unique among all listings of the seller. `rent-` keeps the numbers of the tools apart from the numbers of other goods
- `title`: up to 200 characters
- `description`: plain text or Markdown. OPOTOPO doesn't accept HTML
- `offerType`: the kind of offer from step 2. Without it OPOTOPO takes the item for a product on sale
- `price`: the price in rubles, such as `700.00`
- `priceUnit`: what the price is for. For a rental it's `HOUR`, `DAY`, `WEEK` or `MONTH`, for a service `HOUR`, `DAY`, `PROJECT` or `PIECE`, for a product `PIECE`, `SET`, `KG`, `METER` and other units. Always specify it for a rental: otherwise OPOTOPO shows 700 rubles per hour, not per day
- `attributes`: the characteristics. For the `SELECT` type send a value from the list of OPOTOPO, for example `HAMMER_DRILL` or `Hammer drill`. If the category has no characteristic with this key, OPOTOPO skips it and doesn't report an error
- `images`: `cover` is the first photo, `gallery` is the rest, a list. A photo is an address that starts with `https://` or a path in the files directory of the site, for example `rent/drill.jpg`. How to accept a photo from the administrator is described in [Files](page-elements.md#files)

If a value is `null` or an empty string, the listing keeps what it had before. For example, if the administrator erases the description of a tool, buyers still see the old one.

## 4. Try it in the sandbox

OPOTOPO has a sandbox: you see the listings in it, and buyers don't.

1. On OPOTOPO open the ["Keys" tab](https://opotopo.com/en/profile/developers?tab=keys) and press "+ API key". Tick the "Edit listings" permission, choose "Sandbox" in "Key kind" and copy the key
2. In the admin panel of the site open "Settings", then "OPOTOPO", enter the key and save. Leave "Publish listings" off, drafts are enough for a check
3. Send the items:

   ```sh
   APP_ENV=dev bin/console adzercms:opotopo
   ```

   ```text
   created 2, updated 0, unchanged 0, archived 0
   ```

4. On the "Keys" tab press "Open sandbox" and look at the drafts in "Listings". Check the price, the unit, the characteristics and the photo

Now change the price of one tool, mark the other one as unavailable and run the command again. It answers `created 0, updated 1, unchanged 0, archived 1`.

When everything is right, replace the sandbox key with a usual one and turn on "Publish listings". The site sends all items again, this time to the real account. OPOTOPO checks new listings before it shows them to buyers.

On a server the [scheduler](../maintenance.md#scheduler) runs the command once an hour.

## If OPOTOPO refuses an item

The owner of the site sees the refused items and the reasons in "Settings" → "OPOTOPO", in the "Refused by OPOTOPO" table, and with the `support` module also in the daily to-do list of the operators. The command prints the name of the list, the number of the item and the reason. The site sends the item again an hour later, until OPOTOPO accepts it.

```text
refused rent rent-2: VALIDATION_ERROR {"photos":"PHOTO_REQUIRED"}
```

- `"photos":"PHOTO_REQUIRED"`: goods and rentals aren't published without a photo. A new listing stays a draft
- `"address":"ADDRESS_REQUIRED"`: OPOTOPO shows buyers where the item is, but the seller has no address in the account. The seller adds it on the ["Addresses" tab](https://opotopo.com/en/profile/settings?tab=addresses). If an organization sells, OPOTOPO takes the address of the organization first
- `"description":"WRONG_TYPE:markdownSubset"`: there is HTML in the description. Remove the tags with `Opotopo\SellerApi\Catalog\Text::plain()` and add `"opotopo/seller-api": "^1.5"` to `require` of the module
- `FILE_NOT_FOUND`: there is no such photo in the files directory. The path is in the message
- `CATEGORY_OFFER_TYPE_NOT_SUPPORTED`: the category doesn't take this kind of offer, see step 2
- `ATTRIBUTE_INVALID_TYPE`: the characteristic has no such value, its key is in the message. See the values the category knows at `https://api.opotopo.com/rest/v1/catalog/public/categories/<category>/attributes/<key>/values`

`OPOTOPO unavailable: 401 Unauthorized` means that the key is wrong or has been revoked. Nothing has been sent.

The table shows the number of the item, `rent-2`. To show the name of the tool with a link to its page, add the `AdzerCMS\Opotopo\ItemPages` interface to `RentListings`. Its only method, `pages()`, gets the keys of the refused items and returns an array: the key of the item and `new ItemPage($name, $url)`. If the tool has no page in the admin panel, pass only the name.

## 5. Write a test

The test needs neither a key nor OPOTOPO: `opotopo` comes with the `Marketplace` trait, which answers instead of the marketplace. Tell the site where to find it: add a line to `autoload-dev` in `composer.json` of the site and run `composer dump-autoload`:

```json
"AdzerCMS\\Opotopo\\Tests\\": "vendor/adzercms/opotopo/tests/",
```

Create `modules/rent/tests/RentListingsTest.php`:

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

- `connect()` saves a key in the settings and turns on the answers of the trait
- `$this->synced` holds the requests with the items, `body` is what the site has sent
- `$this->archived` holds the listings that are in the archive now

The trait accepts any item. It won't tell you that the category is wrong or the photo is missing, so check a new module in the sandbox as well.

## If the items belong to different categories

If you know the category of each item, put its ID into the values of this item: a drill gets one category, a ladder another.

If the administrator makes up the categories, the module can't know their IDs. Send the names instead. In `mapping()` write `'shop_category' => 'category'` in place of `'category' => 'category'`, and in `records()` give a list of names from the top category down, for example `['Rental', 'Hammer drills']`.

OPOTOPO doesn't know your category at first and refuses its items: `"category":"SHOP_CATEGORY_UNMAPPED:Rental > Hammer drills"`. The seller opens the ["Sources" tab](https://opotopo.com/en/profile/ads?tab=feeds) in "Listings" and chooses a category of OPOTOPO for yours in the "Your catalog categories" block. Within an hour the site sends the items again, and OPOTOPO accepts them. The seller does this once for each category.

## What else a listing can have

The names for `mapping()` are in [`Catalog.php`](../../packages/opotopo/src/Catalog.php), the [guide to the PHP client](https://opotopo.com/en/knowledge/developers/klient-na-php) describes each of them. The ones you may need first:

- `variants`: several offers in one listing. For example, a drill costs 700 rubles, and with drill bits 900. If the variants are the same for all items, list them: `[['name' => 'Drill only', 'price' => 'price'], ['name' => 'With drill bits', 'price' => 'price_with_bits']]`. If each item has its own, put a list of `record()` into its values and write `['each' => 'variants', 'name' => 'name', 'price' => 'price']`
- `parcel`: the weight in grams and the size in centimeters of the package, if OPOTOPO delivers the goods
- `quantity` in `fields`: how many items you have. Without it OPOTOPO shows one
- `stockTracked` in `fields`: `false` if you don't count how many are left. OPOTOPO shows such an item in stock until you withdraw it from sale, it needs no `quantity`
- `quantityAt` in `fields`: when you counted them, a `DateTimeImmutable`. OPOTOPO takes the orders paid after this moment off the quantity by itself. Without it the moment is when the site starts to read the item, so add it if you count the items earlier, for example many at once

A ready example is [`packages/extensions/src/ExtensionsListings.php`](../../packages/extensions/src/ExtensionsListings.php). The `extensions` module sells modules for AdzerCMS with it.

## If an hour is too long to wait

The site sends the changes once an hour. If somebody has rented the only hammer drill, buyers on OPOTOPO can still order it until the next hour. Your module can tell the site which tool has changed, then the change goes out within a minute.

1. Add a line to `require` in `modules/rent/composer.json` and run `composer update acme/rent`:

   ```json
   "opotopo/seller-api": "^2.5",
   ```

2. In `RentListings.php` import `Opotopo\SellerApi\Catalog\ItemRecord` and `Opotopo\SellerApi\Catalog\KeyedCatalogSource`, add the second one to the interfaces of the class. This interface has one method, `recordsOf()`. It gets the keys of the changed tools and returns those that are on sale now. If a tool isn't in the answer, the site archives its listing. The loop is the same as in `records()`, so move it to a method of its own, `listed()`:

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

   /**
    * @param array<string, mixed> $conditions
    *
    * @return iterable<ItemRecord>
    */
   private function listed(array $conditions): iterable
   {
       foreach ($this->tools->findBy($conditions) as $tool) {
   ```

3. Name the tool in the place where your module saves it. The `AdzerCMS\Opotopo\Changes` service comes through the constructor:

   ```php
   $this->em->flush();
   $this->changes->note('rent', [(string) $tool->getId()]);
   ```

   `note()` takes the name of the list from `name()` and the keys you give to `record()`. Call it after `flush()`: otherwise the site may read the tool before the change is in the database and send the old values. If you save the tool in a transaction, call `note()` in the same transaction.

On a server the [scheduler](../maintenance.md#scheduler) looks for named items every minute. To send them at once, run `bin/console adzercms:opotopo-changes`. The hourly command still compares all the items: if you forget to name a tool somewhere, OPOTOPO gets the change too, only later.

The products of the `shop` module already go this way. If your module changes their price or stock, see [the guide to extending the shop](../../packages/shop/docs/extending.md#when-the-price-or-the-stock-changes).

## If the module has to know about orders

If the module counts how many items are left, an item sold on OPOTOPO has to come off that number. Write a class that implements [`OrderListener`](../../packages/opotopo/src/Order/OrderListener.php). The site calls its methods as soon as something happens on OPOTOPO:

- `changed()` is called when a buyer pays for an order, after every change of its status and at every step of a return. The method gets the order. Its `status` is `PENDING` while the seller hasn't handed the goods over, `RECEIVED` once the buyer has them, and `CANCELLED` if the order is cancelled. `items` lists the goods: `sku` is the one the module gave in `records()`, `quantity` is how many the buyer took, `refundedQuantity` is for how many of them the buyer has got the money back, `restockedQuantity` is how many have come back to the seller, `id` is the number of the purchase. The buyer often gets the money before the goods come back, and goods lost on the way never do, so add only `restockedQuantity` to your stock
- `fulfillment()` is called when a buyer has returned a purchase: OPOTOPO tells the site only the number of the purchase. Find the order it is in and return the `id` of this order, the site calls `changed()` with it. If the purchase isn't yours, return `null`

The site can call `changed()` twice for the same order in the same status. For each order save its `id`, the numbers of its purchases and what you did for them, or the second call takes the item off once more. The method also gets orders for goods of other modules, so skip each `sku` that isn't yours.

The key of the administrator needs two more permissions, "Orders and sales" and "Event webhooks". The settings page of the `opotopo` module names them as soon as your class is on the site. Within an hour after the key is saved, the site subscribes to the orders by itself. If the key lacks a permission, the same page says so.

If the site was down when an order came, your class gets the order within an hour after the site is up again. To get it at once, run `bin/console adzercms:opotopo-events`.

To let the administrator hand the goods over on the page of the order in your module and not in the OPOTOPO account, take the [`Fulfillments`](../../packages/opotopo/src/Order/Fulfillments.php) service through the constructor and call `fragment()` with the `id` of the order. The method returns an array: `template` is the template, `context` is the data for it. Pass this array to the page as `opotopo` and include the template:

```twig
{% if opotopo %}{% include opotopo.template with opotopo.context only %}{% endif %}
```

The page shows the status of the order on OPOTOPO and the buttons: hand over for delivery, hand over by the code of the buyer, cancel, open the label and the waybill. When the administrator presses a button, the site calls `changed()` with the new status. If your class has found no goods of its own in the order, `fragment()` returns `null`.

The `Marketplace` trait answers for orders as well, see [the test of the events](../../packages/opotopo/tests/EventsTest.php) and [the test of the buttons](../../packages/opotopo/tests/FulfillmentsTest.php).

## If the module can work without OPOTOPO

A company can rent out tools without a marketplace. If you don't want every site with your module to enable `Opotopo`, move `adzercms/opotopo` from `require` to `require-dev` for the tests and add it to `suggest`:

```json
"require-dev": {
    "adzercms/opotopo": "^1.0"
},
"suggest": {
    "adzercms/opotopo": "the tools go to OPOTOPO as listings"
},
```

On a site without this package there is no `Catalog` interface, and the site can't load `RentListings`. In `modules/rent/src/RentBundle.php`, add `'../src/RentListings.php'` to the list in `exclude()` and make a service of this class only when the interface exists:

```php
use AdzerCMS\Opotopo\Catalog;
```

```php
if (interface_exists(Catalog::class)) {
    $container->services()->set(RentListings::class)->autowire()->autoconfigure();
}
```

If the owner turns off your module, the site archives its listings within an hour. If the owner turns off `opotopo` itself, the listings stay on OPOTOPO as they are: there is nobody to archive them, and the seller does it by hand.

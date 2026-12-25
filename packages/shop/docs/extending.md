# Extending the shop

English | [Русский](extending.ru.md)

You can write a module of your own for the `adzercms/shop` shop: add a filter to the catalog, a discount, a field to the product card or a way to pay. The code of the shop doesn't have to change.

1. Create a module by the [Writing a module](../../../docs/module-development.md) guide.
2. Add `adzercms/shop` to `require` in `composer.json` of your module.
3. Find the interface for your task in the table and write a class that implements it in `src/` of your module. The bundle from the module template registers classes of `src/` by itself. If you wrote the bundle by hand, register the class in its `loadExtension()` method: the shop doesn't see an unregistered class and reports no error.

| Task | Interface or class |
|---|---|
| Add a filter or a sort order to the catalog | [`Catalog\CatalogFilter`](#catalog-filters) |
| Show prices of your own instead of the prices of the shop, such as prices in dollars | [`Sale\PriceList`](#price-lists) |
| Tell the shop the rate of a currency | [`Sale\CurrencyRates`](#the-rate-of-a-currency) |
| Lower the prices of products for everyone, as in a sale | [`Sale\ProductDiscount`](#product-discounts) |
| Give a discount that depends on the whole cart, such as "10% off from 3 pieces" | [`Sale\CartDiscount`](#cart-discounts) |
| Give a discount the buyer turns on in the order form, such as a promo code | [`Sale\OrderDiscount`](#order-discounts) |
| Set a price for one buyer, limit the quantity, forbid the purchase | [`Sale\SaleRule`](#sale-rules) |
| Add fields to the product card in the admin panel | [`Form\ProductSection`](#product-card-in-the-admin-panel) |
| Add fields to the category form | [`Form\CategorySection`](#category-form-in-the-admin-panel) |
| Compose the name and the description of a product from its data | [`Form\TextComposer`](#name-and-description-of-a-product) |
| Show a block of your own on the product, cart or order page | [`Place\Places`](#pages) |
| Let a visitor mark products, as in favorites | [`Place\Marks`](#let-a-visitor-mark-products) |
| Put a watermark on photos | [`Photo\PhotoDisplay`](#product-photos) |
| Make a "Buy now" button | [`Checkout`](#buying-without-the-cart) |
| Add a way to pay | [`Payment\PaymentWay`](#ways-of-payment) |
| Run your code after an order, a payment or a cancellation | [order events](#order-events) |
| Add characteristics, files and 3D models to the listings of products on OPOTOPO | [`Listing\ListingDetails`](#listings-on-opotopo) |
| Send a new price or stock of your module to OPOTOPO within a minute | [`OffersChanged`](#when-the-price-or-the-stock-changes) |

All classes in the table are in the `AdzerCMS\Shop` namespace.

Keep the data of the module in separate tables. These tables can refer to a product, a product variant, a category or an order item. Don't add columns to the tables of the shop itself.

Below, a position is what the buyer puts into the cart: the whole product if it has no variants, or one variant, such as a T-shirt of size M.

A complete example is the `adzercms/stock` module, its code is in `packages/stock`. The module adds a Stock section to the product card and an "In stock" filter to the catalog, doesn't let anyone order more than there is in stock, and reduces the stock after an order.

## Catalog filters

`CatalogFilter` adds a filter to the shop page and the category pages. The buyer's choice is kept in the page address, so a link to the filtered products can be sent to someone else.

The interface has four methods:

- `key()` returns the name of the filter. The buyer's choice is written in the address under this name: with the name `stock` the address ends with `?stock=1`
- `accept($value, $pages)` checks the value from the address. The `$pages` array holds the open page and the categories nested in it, the key is the category ID, the main page of the shop has the key `0`. Return an array with the same keys that gives the filter value for each page. If a page doesn't need the filter, leave the page out of the answer
- `narrow($products, $value)` adds a condition to the query that selects products for the page
- `panel($category, $value)` returns a `CatalogPanel`, everything the buyer sees in the filter

In the `narrow()` method:

- The product in the query is named by the `CatalogFilter::PRODUCT` constant, the category by `CatalogFilter::CATEGORY`
- Start the names of your aliases and parameters with the name of the filter, so that they don't clash with names from another filter
- For a condition on your own table use an `EXISTS` subquery. If you attach the table with a `JOIN`, one product can appear on the page several times
- To make the filter sort products as well, return a `CatalogOrder`, and without sorting return `null`. When two filters set a sort order, the shop uses the one whose service has the lower priority
- For a condition on the price call `expression($products)` of the `Sale\ShownPrices` class and put the answer into the condition. To sort by the price, return `new CatalogOrder(CatalogOrder::PRICE)`. The filter then counts by the prices the buyer sees, even if a module has replaced them

To choose the order the catalog opens in, implement `Catalog\DefaultOrder`. The `order($values)` method gets the filter values of the page and returns a `CatalogOrder`, or `null` to keep the order set by the shop owner. This order works until a filter sorts the products.

In `CatalogPanel` set:

- `template` and `context` — the template with the filter fields and its variables
- `conditions` — the conditions the buyer has chosen, such as "under $50". Each condition is shown next to the filter as a link with a cross, and a click on the link removes the condition. If other conditions should stay in the filter after that, put their value into `rest`
- `title` — the title of the page with this filter, if you need one
- `order` — a separate template for the sort field. A site design can show sorting apart from the filters, for example above the products
- `ranking` — the name of the order your filter sorts by on its own, such as "Best match first" of a search. The template of the sort field gets it as `ranking` and shows it as the chosen order until the buyer picks another

## Price lists

`PriceList` replaces the prices of the shop with the prices of your module. For example, the site has a second address for buyers from abroad, and a mug that costs ₽3,000 on the main address is sold there for $30. The buyer sees $30 in the catalog, on the product page and in the cart, a catalog filter "under $35" finds this mug, and the sort order by price uses $30 too.

The interface has three methods:

- `currency()` returns the code of the currency, such as `USD`. If the open page doesn't need your prices, like a page of the main address in the example, return `null`: the shop shows its own prices. When two modules return a currency, the shop takes the prices of the module whose service has the higher priority
- `prices($products)` gets the products the page shows. Return an array of `Price` objects. In a `Price`, `current` is the price and `was` is the old price, which the buyer sees crossed out. Give each variant a price under the key `Offer::join($product->getId(), $variant->getId())`, and each product under the key `$product->getId()`: for a product with variants it is the lowest of their prices, and `from: true` adds the word "from" to it
- `expression($products)` returns the price for the query that selects products of the catalog. Attach the table with your prices to the query in this method. The table must have one row per product, otherwise the product appears in the catalog several times

```php
public function expression(QueryBuilder $products): string
{
    $products->leftJoin(LowestPrice::class, 'my_module', 'WITH', 'my_module.product = '.CatalogFilter::PRODUCT);

    return 'my_module.amount';
}
```

If you leave a product or a variant out of the answer of `prices()`, the buyer can't add it to the cart and reads that it has no price yet.

### Keep the prices in a table

Suppose your module keeps the dollar prices in its own table, and the owner has raised the price of a mug from ₽3,000 to ₽3,300. The price in dollars has to change too. Implement `Sale\StoredPriceList` instead of `PriceList`: it has a fourth method, `recount($tags, $product)`. The shop calls it each time it recounts its own prices — a product is saved, a sale starts or ends, and once a night. Save your new prices in this method and return the number of products whose price has changed.

- `$tags` holds the [price tags](#product-discounts) with the regular prices in rubles
- `$product` is the product the administrator has saved. When it is `null`, the shop recounts all the products
- To apply the sales to your prices, put your price into each tag by `$tag->at('30', 'USD')` and pass the tags to `of()` of the `Sale\Discounts` class. It returns the prices with a discount under the keys of the tags
- To get the price of a product from the prices of its variants, call `Price::lowest()`

When your prices change for a reason of your own, such as a new rate, call `recount()` of the `Sale\Prices` class.

### The rate of a currency

The shop itself also has sums in rubles, such as the price of delivery. If the owner hasn't set the price of delivery for the address with dollars, the shop converts the one in rubles. For that your module implements `Sale\CurrencyRates`: its `rate('USD')` method returns how many rubles one dollar costs, or `null` if you don't know the rate. Without a rate the shop doesn't offer paid delivery at this address.

In your own module call `into('USD', '3000')` of the `Sale\Exchange` class: it converts rubles by this rate and rounds the sum up to a whole dollar. `rubles('USD', '38')` converts back to rubles, to the kopeck: the shop uses it to tell how many rubles the bank charges for an order in dollars.

## Product discounts

`ProductDiscount` lowers the prices of products for all visitors. For example, the owner of a shop gives 20% off all mugs until Sunday, and a mug for $30 costs $24. The buyer sees the new price, the old one crossed out next to it and "−20%". A catalog filter "under $25" finds this mug, and the sort order by price uses $24 too.

The `prices()` method gets a list of price tags. A price tag is a product or, if the product has variants, one of its variants: a T-shirt of sizes S and M has two tags. A tag gives the IDs of the product, the variant and the category — `$tag->product`, `$tag->variant`, `$tag->category` — and the regular price, `$tag->price`, with its currency, `$tag->currency`. The currency is not always the ruble: a module with [prices of its own](#price-lists) asks for discounts on them too, so take a percent of the price, not a fixed sum. Return an array: the key is `$tag->key()`, the value is the new price. Leave out the tags without a discount.

```php
return [$tag->key() => Money::percent($tag->price, '80')];
```

The shop saves the new prices and doesn't call `prices()` when a visitor opens a page. So call `recount()` of the `Sale\Prices` class each time a sale starts, ends or changes: the shop calls `prices()` of all modules and saves the new prices. If the module doesn't do this, buyers see the old prices until night, when the shop recounts the prices itself. The shop also recounts them without the module when the administrator saves a product or moves a category into another one.

When two modules lower the price of one product, the buyer gets the lower of the two prices. The shop ignores a price that is zero or not lower than the regular one.

## Cart discounts

`CartDiscount` lowers prices depending on what is in the cart. For example, the shop gives 10% off when the buyer takes 3 mugs or more. The buyer puts 2 mugs at $30 into the cart and sees $60. After the third mug each of them costs $27: the cart shows this price, the old one crossed out, the words "10% off from 3 pieces" and the size of the discount in the total. The catalog and the product page still show $30.

The `prices()` method gets a list of the cart lines. A line has the position, `$line->offer`, and the number of pieces, `$line->quantity`. Products that can't be bought aren't in the list. Return an array: the key is `$line->offer->key()`, the value is a `CartPrice` object with the price of one piece and the text that explains the discount to the buyer. Leave out the lines without a discount.

```php
return [$line->offer->key() => new CartPrice(Money::percent($line->offer->price(), '90'), t('my_module.from_three'))];
```

`$line->offer->price()` already includes product discounts and sale rules, so your discount is counted from the lowered price. When two modules lower the price of one line, the buyer gets the lower of the two prices.

A discount can end while the buyer is filling in the order form. If the products have become more expensive, the shop doesn't take the order at once: the form opens again with a message and the new total, and the buyer decides whether to send it.

## Order discounts

`OrderDiscount` lowers the prices of an order when the buyer asks for it in the order form. For example, the buyer enters the promo code `SPRING`, and a mug for $30 goes into the order at $27. The line of the cart above the form still shows $30, and the totals below it get a line of your discount: −$3.

The `offer($purchase)` method is called when the form opens, each time the buyer changes your fields and once more when the buyer sends the form. `$purchase->buyer` is the user, or `null` if the visitor hasn't signed in. `$purchase->lines` are the lines of the cart with all other discounts already in the prices. `$purchase->input('my_module')` returns the fields of your module, or `null` while the form hasn't been sent yet. If there is nothing to offer to this buyer, return `null`. Otherwise return a `DiscountOffer`:

- `title` — the name of the discount in the totals of the cart, such as "Promo code"
- `template` and `context` — the template with your fields and its variables. Start the names of the fields with the name of the module: `my_module[code]`. Give each field an `id`: when the buyer changes a field, the shop counts the totals again and replaces your part of the form, and only a field with an `id` keeps the focus
- `prices` — the new prices: the key is `$line->offer->key()`, the value is the price of one piece. The shop ignores a price that is zero or not lower than the present one
- `refusal` — the reason why the order can't be taken with this discount, such as "This code has expired". The shop doesn't create the order and opens the form again with this reason
- `step` — a function that saves your record of the discount, such as a mark that the code has been used. The shop calls it with the new order in the same transaction. If the code has been used by someone else in the meantime, throw an [`OrderRefused`](#refuse-an-order) exception in it, and there is no order

```php
return new DiscountOffer(
    t('my_module.code'),
    '@MyModule/_code.html.twig',
    ['code' => $code],
    [$line->offer->key() => Money::percent($line->offer->price(), '90')],
    step: function (Order $order) use ($code): void {
        $this->em->persist(new UsedCode($code, $order));
    },
);
```

The order, the receipt and the bill get the new prices, and the ways of payment get the new total. When two modules give a discount, the module whose service has the higher priority goes first, and the second one counts its discount from the already lowered prices.

An order can be cancelled. If the buyer should be able to use the discount again after that, give it back in a listener of [`OrderCancelled`](#order-events).

## Sale rules

`SaleRule` changes the terms on which a product is sold. For example, a module can show a wholesale buyer another price or not let anyone order more than there is in stock.

The `terms()` method gets a list of positions and the user, if they are signed in. Return an array: the key is `$offer->key()`, the value is a `Terms` object with the new terms. Leave out positions for which nothing changes.

```php
return [$offer->key() => new Terms(limit: 3, price: '990.00')];
```

- `limit` — how many pieces can be bought in one order
- `price` — the price. The filters and the sort order of the catalog don't use it
- `was` — the old price. The buyer sees it crossed out next to `price`
- `refusal` — the reason why the product can't be bought. The buyer sees it instead of the cart button, and the reason can have a link
- `delivered` — set it to `false` if the product doesn't need delivery, such as an e-book
- `subject` — the item type in the receipt
- `left` — how many pieces are left, if your module counts them. The shop sends this number [to OPOTOPO](#listings-on-opotopo). To keep a buyer from ordering more, set `limit` too

The new terms apply everywhere: in the catalog, on the product page, in the cart and at checkout.

Several modules can change the same position. The shop then takes the lowest `limit` and the lowest `left`, and removes delivery if at least one module has turned it off. The price with its old price, the refusal reason and the item type come from the module whose service has the higher priority.

## Product card in the admin panel

`ProductSection` adds a section with fields to the product page in the admin panel. You can also add fields to each variant of the product.

- `key()` returns the name of the section. Field names in the template start with it: `stock[quantity]`
- `panel($form)` returns the title of the section, the template with fields and the variables for the template. Put the fields for variants into a separate template and set it in `row`. A field that belongs next to the price of the product goes into one more template, set it in `price`. If the module has only such fields, leave out the title and the template of the section
- `check($form)` checks what the administrator has entered. Return an array of errors where the key is the field name. If there are no errors, return an empty array
- `save($form, $variants)` saves the data of the section. The product and your data are saved in one transaction: if `save()` fails, the product stays as it was too
- `stored($product)` returns the data of the section that is in the database now

`$form->input('<section name>')` returns the entered values, `$form->uploads('<section name>')` returns the uploaded files.

The `stored()` method is for the case when two administrators have opened the same product. The first one has saved changes, and the second one still has the old data on the screen. The shop compares the answers of `stored()` at the moment the form was opened and at the moment it is saved, sees the difference and doesn't let the second administrator erase the work of the first.

Return simple values from `stored()`: numbers, strings and arrays. Get them with a query to your table. Don't load entities related to product variants here: a variant may be deleted by the same save.

## Category form in the admin panel

`CategorySection` adds the same kind of section to the category form, and its methods are the same. The entered values and files come from the category form, `CategoryForm`. The `save($form, $category)` method gets the category itself, a new category already has its ID by then.

## Name and description of a product

`TextComposer` fills in the name and the description of a product for the administrator. For example, the administrator has entered a capacity of 5 t for a crane, clicks "Compose" under the name, and the field gets "Overhead crane, 5 t". The administrator can edit the text before saving the product.

The shop shows the "Compose" button under the name, under the description and under each of their translations as soon as a module has such a class. When two modules have one, the shop calls the one whose service has the higher priority.

- `compose($form, $text)` is called by a click on the button. `$form` is a `ProductForm` with everything entered on the page, saved or not. `$text` is the field to fill in: `ProductText::Name` or `ProductText::Description`. Return the text, or a `Refusal` with the reason: the reason appears under the field, and the text in it stays
- The method is called in the language of the field: under the English translation `$form->category->getName()` returns the English name of the category

## Pages

### Show your own block

A module can show a block of its own on a page of the shop. How to do it is described in [Show a block on a page of the site](../../../docs/module-development/admin-and-account.md#show-a-block-on-a-page-of-the-site) of the module guide. A constant of the `Places` class sets the place of the block:

- `CATALOG_HEAD` — above the catalog, on the shop page and on the pages of categories. For example, you can show a banner here. When the buyer changes the filters, the block stays as it is
- `CATALOG` — next to the conditions the buyer has chosen in the catalog filters. While no conditions are chosen, the block isn't shown
- `PRODUCT` — on the product page between the description and the price, `PRODUCT_AFTER` — at the bottom of the product page
- `PRODUCT_GALLERY` — in the gallery, after the product photos. For example, you can show a video or a 3D model here. Pass `label`, the name of the frame, and `thumbnail`, the address of a small picture, to the template: a site design needs them for the button that opens the frame. If there is no picture, pass `null`
- `PRODUCT_BUY` — next to the "Add to cart" button
- `CART` — on the cart page, `CART_HEAD` — next to the heading of a cart that has products in it
- `ORDER` — on the buyer's order page, `ADMIN_ORDER` — on the order page in the admin panel
- `PURCHASES` — in the account area, under the buyer's orders. If your module has a list of purchases of its own, show this place under it too
- `ADMIN_PRODUCTS` — a tab above the product list in the admin panel

### Add to product lists

- `ProductCards` adds your data to the product cards of the catalog, such as a rating
- `ProductActions` puts your button in the corner of a product card and on the product page, such as "Add to favorites". The buttons go by the priority of the services: the higher one is first. Give the button the `icon-act` class, a design of the site places it
- `ProductRows` adds a note under the product name in the list of the admin panel, such as "No weight set"
- `ProductSchema` adds properties to the JSON-LD markup that search engines use to show the product. Properties the shop has already filled in can't be changed

`ProductCards`, `ProductActions` and `ProductRows` get all the products of the page at once. Load the data for all of them with one query, not with a separate query for each product.

### Let a visitor mark products

In a wish list or a comparison the visitor clicks a button of a product, the button changes its color at once, and the page doesn't reload. The shop has the button and the script for this. Your module remembers which products are marked.

1. Return the `@Shop/_mark.html.twig` template from the `actions()` method of `ProductActions` with these variables:
   - `product` — the product
   - `marked` — `true` if the visitor has already marked the product
   - `action` — the address the button sends the click to, with the product ID in it
   - `list` — the address that returns the IDs of all the marked products
   - `glyph` — an icon from `@Theme/_icons.html.twig`, such as `heart`
   - `label` — the tooltip of the button with the name of the product, such as "Wish list: Mug"
2. Add the script to the pages of the site. Show a template with this tag at `Fragment::HEAD`:

   ```twig
   <script type="module" src="{{ asset('bundles/shop/marks.js') }}"></script>
   ```

3. Write a controller for both addresses. The `Marks` service comes through the constructor and prepares the answers, `$this->wishes` is your class that keeps the marked products:

```php
#[Route('/shop/wishes', name: 'my_module_wishes', methods: ['GET'])]
public function list(): Response
{
    return $this->json($this->wishes->ids());
}

#[Route('/shop/wishes/{id}', name: 'my_module_wish', defaults: [CsrfGuard::OWN => true], methods: ['POST'])]
public function mark(int $id, Request $request): Response
{
    $this->wishes->put($id, Marks::asked($request));

    return $this->marks->marked($request, $this->wishes->ids());
}
```

`Marks::asked()` returns `true` if the visitor wants to mark the product, and `false` if they want to remove the mark. When the visitor goes back in the browser, the script asks the first address and shows the present marks.

Instead of `marked()` return another answer if the product can't be marked:

- `refused($request, $refusal)` — the visitor sees the reason from the `Refusal`, such as "You can compare up to 4 products", and the button goes back to its former state
- `guest($request)` — the visitor has to sign in first. The sign-in window opens over the page

You can also show how many products are marked, for example in a link to the page of the module. Put the address of `list` into the `data-marked` attribute, and the number from which the link is visible into `data-least`:

```twig
<a href="{{ path('my_module_page') }}" data-marked="{{ path('my_module_wishes') }}" data-least="1"{{ count < 1 ? ' hidden' }}>Wish list <b data-count>{{ count }}</b></a>
```

### Pick products of the catalog

If your module needs products outside the catalog page, for example for a letter about new products, take them from the `Products` service:

- `selection($categories, $values)` returns a query for the products on sale. `$categories` is a list of category IDs, `null` means the whole shop. `$values` are the filter conditions, get them from `CatalogFilters::accept()`. You can add your own conditions to the query by the same rules as in the `narrow()` method
- `ranked($ids)` returns the products on sale in the same order as their IDs in the list
- `kept($record, $moment, $user, $table)` returns a page of the products the user has a record of your module for, the latest first, as in favorites. `$record` is the class of the record with the `user` and `product` fields, `$moment` is the name of its field with the date

### Use the templates of the shop

You can show the same cards and buttons on your page as in the catalog:

- `@Shop/_cards.html.twig` shows product cards. Pass the list of products as `products` and the heading level as `level`, for example `2` for `<h2>`. If a site design changes this template, the cards change on your page too
- `@Shop/_buy.html.twig` shows the "Add to cart" button. If the product has variants, there is a link to choose one instead of the button, and if the product can't be bought, there is the reason. On a page with a list of products also pass `offers` from the `shop_offers()` function, otherwise each product takes separate database queries. `class` sets the class of the button. If your page has a list of products, give each of them `id="product-5"` with the ID of the product and pass `card: true`: after a click the buyer comes back to the same product and not to the top of the page
- `@Shop/cabinet/_products.html.twig` shows products as rows in the account area: the photo, the name, the price and the button to buy. Pass `products` and `level`. To add your own button to each row, connect the template by `embed` and put the button in the `mark` block, the product of the row is `product` there
- `@Shop/_browse.html.twig` shows a button that opens the shop, for a page with nothing to show yet

Functions for templates:

- `shop_products(8)` returns the first eight products of the shop page, in the order the owner has set
- `shop_offers(products)` returns positions with prices and refusal reasons, grouped by product ID
- `shop_prices(products)` returns the price of each product by its ID. To show it, include `@Shop/_price.html.twig` and pass it as `price`. The price of a position is `offer.shown`
- `shop_currency()` returns the code of the currency of these prices. Pass it to the `precise` filter when you show a sum: `{{ sum|precise(shop_currency()) }}`. An order keeps the currency it was placed in, so show its sums by `order.currency`: `{{ order.total|precise(order.currency) }}`. In PHP these are `Order::getCurrency()` and `Money::precise()`
- `cart_holds(offer.key)` tells whether the position is in the buyer's cart. If it is, you can show a link to the cart instead of the "Add to cart" button
- `shop_item_products(items)` returns the products of order items, with photos. If the owner has deleted or hidden a product, the product isn't in the answer

For the best-selling products `product.popular` is `true`: this is how the catalog knows where to put the "Popular" mark.

### Make a page of your own for a product

If your module opens its own page for a product, such as a page of reviews, these services will help:

- `Trail::product($product, $beyond)` returns the breadcrumbs: the shop, the categories, the product. Pass your page as `$beyond`, a list of links with `name` and an absolute `url`. Show the result with the `@Theme/_crumbs.html.twig` template
- `Orders::purchased($user, $product)` tells whether the user has bought the product. An order counts once it's paid or done and until it's cancelled

## Product photos

`PhotoDisplay` lets you show processed photos on the site instead of the original ones, for example with a watermark. The original files stay on the server.

- `path($original)` gets the path of the original file and returns the path of the processed one
- `version()` returns the number or the name of the current processing, such as `watermark-2`. When you change the watermark, change the version too. Browsers keep a photo for a year and go on showing the old one without a new version. To turn the processing off, return `null`

While the processing is on, the original photo can't be opened by a direct link: the site shows the processed one. If several modules process photos, the module whose service has the higher priority applies.

### Show a photo in your template

Include the `@Shop/_photo.html.twig` template and pass:

- `file` — the photo, such as `photo.file` from `product.photos`
- `alt` — the caption of the photo
- `sizes` — the width of the photo on the page, as in the `sizes` attribute of the `<img>` tag. The browser uses it to load a file of the right size
- `class` — a CSS class, if you need one
- `lazy: false` — if the photo is visible right after the page opens. Other photos load when the visitor scrolls to them

If you need only the address of a photo and not a tag:

- `shop_photo(product.photo)` — the address of the photo
- `shop_photo(product.photo, true)` — the address with the domain of the site, for example for an email
- `shop_photo_thumbnail(product.photo)` — the address of a reduced photo

## Buying without the cart

This is how to make a "Buy now" button. The buyer clicks it on the product page and goes straight to checkout, and the products already in the cart stay there.

Show the button at `Places::PRODUCT_BUY`, inside the product form:

```twig
<button class="button secondary" type="submit" formaction="{{ path('my_module_choose') }}">Buy now</button>
```

The product form is sent by POST, and so is the order form. That is why the controller has two addresses: the first one takes the chosen product and redirects to the second one, where the buyer fills in the order. `Cart`, `Checkout` and `OrderPage` come to the controller through its constructor.

```php
#[Route('/buy', name: 'my_module_choose', defaults: [CsrfGuard::OWN => true], methods: ['POST'])]
public function choose(Request $request): Response
{
    return $this->redirectToRoute('my_module_buy', array_filter([
        'product' => $request->request->getInt('product'),
        'variant' => $request->request->getInt('variant'),
        'quantity' => $request->request->getString('quantity'),
    ]), Response::HTTP_SEE_OTHER);
}

#[Route('/buy/order', name: 'my_module_buy', methods: ['GET', 'POST'])]
public function buy(Request $request, #[CurrentUser] ?User $user): Response
{
    $placed = $this->checkout->placed($request);
    if (null !== $placed) {
        return $this->page->open($placed);
    }

    $product = $request->query->getInt('product');
    $line = $this->cart->pick($product, $request->query->getInt('variant') ?: null, $request->query->getString('quantity', '1'));
    if ($line instanceof Refusal) {
        $this->addFlash('error', $line->reason);

        return $this->redirectToRoute('shop_product', ['id' => $product], Response::HTTP_SEE_OTHER);
    }

    $input = $request->isMethod('POST') ? $request->request : null;
    $order = null === $input ? [] : $this->checkout->take($request, $user, [$line]);
    if (!\is_array($order)) {
        return $this->page->taken($order);
    }

    return $this->render('@MyModule/buy.html.twig', [
        'action' => $request->getRequestUri(),
    ] + $this->checkout->form([$line], $user, $input, $order));
}
```

The product form has no `_token` field, so without `CsrfGuard::OWN` the first address answers with error 403. The first address changes nothing on the site, so it is safe to leave it without the token.

What happens at the second address:

1. `Checkout::placed()` checks whether the buyer has sent the same form twice, for example with a double click. If the order already exists, `OrderPage::open()` shows it. This check goes first: the first order may have taken the last product in stock, and then `Cart::pick()` returns a refusal instead of the order.
2. `Cart::pick()` checks whether the product can be bought in this quantity. The product isn't added to the cart.
3. `Checkout::take()` creates the order. If the buyer has filled in the form with errors, the method returns an array of errors, and the form opens again. If the buyer has only changed a [discount](#order-discounts), the method also returns an array, and the form opens with the new totals. If a robot has sent the form, the method returns `null` and there is no order.
4. `OrderPage::taken()` sends the buyer to the payment, or to the order page if nothing has to be paid now.
5. `Checkout::form()` prepares the variables for the order form. In your `buy.html.twig` template include the form of the shop, `@Shop/_checkout.html.twig`. Show the lines of `totals`, each with a `label` and a `sum`, in an element with `id="order-totals"`: the shop replaces it when the buyer changes a discount.

If the module needs the cart itself, the `Cart` class has three more methods:

- `held()` returns the contents of the cart: position keys and quantities
- `read($held)` finds the products, prices and refusal reasons for such a list. The cart doesn't change
- `join($lines)` adds products to the cart. If there are already 2 pieces in the cart and you add 3, there will be 3, not 5

## Ways of payment

`PaymentWay` adds a way to pay to the checkout page. The ways the shop has from the start work the same way: online, from the balance and on receipt.

- `key()` — a short name of the way, up to 16 characters. The name is written into the order, so don't change it later
- `label()` — the name the buyer and the shop owner see
- `prepaid()` — return `true` if the order has to be paid in advance, and `false` if the buyer pays on receipt. A way with payment on receipt isn't offered when the cart has products without delivery
- `choices($purchase)` — the options of this way on the checkout page. If the way is turned off in the settings, return an empty array. If the way doesn't suit this particular buyer, return a `Refusal`: the buyer sees the reason and a link to where it can be fixed
- `pledge($purchase, $option)` — the shop calls this method when the buyer has clicked "Place the order"
- `cancel($order, $write)` — the shop calls this method when an order is cancelled, see [below](#cancel-an-order)

A way can add its own fields to the order form, such as a gift card code. Set the template with the fields in `PaymentChoice` and start field names with the name of the way: `voucher[code]`. `Purchase::input()` returns the entered value. The errors you have found in the fields come to the template in the `refusals` variable. Pass a short note next to the name, such as the sum to be charged, in `note`.

### Accept an order

The `pledge()` method returns one of three answers:

- `Pledge::of()` — everything is fine, the order can be created
- `Pledge::refused($refusal)` — the order can't be paid this way, for example there isn't enough money on the balance
- `Pledge::mistyped($refusals)` — the buyer has made a mistake in the fields of the way. Return an array of errors where the key is the field name

Sometimes you need to save a record of your own together with the order, such as a bill. Then pass a function to `Pledge::of()`. Open a transaction in it, call `$write()` so that the shop saves the order, and save the bill:

```php
return Pledge::of(function (Order $order, \Closure $write) use ($purchase): ?Refusal {
    $this->em->wrapInTransaction(function () use ($order, $write, $purchase): void {
        $write();
        $bill = new Bill($order, $purchase->buyer);
        $this->em->persist($bill);
        $order->waitUntil($bill->getDue());
    });

    return null;
});
```

`Order::waitUntil()` sets the time by which the buyer has to pay for the order. Without this call the term from the shop settings applies.

If you need to hold the buyer's money before the order, do it before calling `$write()`. When the money can't be held, return a `Refusal` and don't call `$write()`, then the order isn't created.

### Payment, cancellation and refund

When money has come or has been returned, tell the shop about it through the `Settlement` class:

- `pay($order)` marks the order as paid. If the order has been cancelled or paid by this time, the method returns `false`, and the money has to be returned to the buyer. The call `pay($order, true)` brings a cancelled order back to work instead
- `refund($order)` marks that the money for a cancelled order has been returned. The order can't go back to work after that
- `revoke($order)` removes the payment mark, for example if the bank has reversed the payment. The order awaits payment again
- `lapse($order)` cancels an order that hasn't been paid, for example when your bill has expired. If the term of the order itself has expired, the shop cancels the order without your help

Change the order and your payment record in one transaction. Lock your record first and call `Settlement` after that: in the other order, two payments at the same time can block each other.

When the transaction is over, call `Orders::announce($order)`. The buyer gets an email that the order is paid or cancelled, and the owner is told about a new order.

### Cancel an order

The `cancel($order, $write)` method of your way runs on every cancellation: the order may have been cancelled by the owner, by the shop itself or by your module.

1. Open a transaction and lock your payment record.
2. Call `$write()` so that the shop cancels the order. If the buyer has already paid and your module returns the money by itself, call `$write(true)`. Such an order can't go back to work.
3. Check the answer of `$write()`. If it is `false`, the order must not be cancelled: for example, the buyer has managed to pay for it, or the money has already been returned. Then change nothing and return an empty `Cancellation`.
4. If it is `true`, cancel your bill and return the money.
5. Return a `Cancellation` with a message for the owner. In `returned` write that the money is being returned to the buyer, in `reminder` what is left for the owner to do, such as transferring the money by hand.

### Payment page and receipt

If the way has a payment page of its own, implement `PaidFromPage`. The `offer($order)` method returns the address of this page. The buyer goes there right after checkout and can open it later with a button in the order. The `charge($order)` method returns how many rubles the buyer will be charged: an order in another currency shows this sum next to the button. While the payment isn't set up, return `null`, and there is no button in the order.

If a receipt is needed when an order is handed over, implement `ClosedByReceipt`. The `handOver($order)` method is called when the owner has marked the order as handed over, or when an order without delivery is paid. The `reopen($order)` method is called when the owner has returned a handed over order to work.

## Order events

To run your code when something has happened to an order, listen to an event:

- `OrderTaken` — the buyer has placed the order on the site, or an order paid on OPOTOPO has come
- `OrderPaid` — the order is paid
- `OrderCancelled` — the order is cancelled. If the products don't come back together with the cancellation, `$event->restocked` is `false`: this is how an order placed on OPOTOPO is cancelled
- `ItemsReturned` — the products of an order placed on OPOTOPO have come back to the seller. In `$event->quantities` the key is the ID of the order item, the value is how many pieces have come back this time. The event also comes after the cancellation of the order
- `OrderResumed` — a cancelled order is back in work. This happens if the owner has changed the order status, or if the buyer has paid after the cancellation. In the second case `OrderPaid` comes next
- `SaleChanged` — the order has become sold or is no longer sold, `$event->order->isSold()` tells which. An order is sold once it is paid, and with payment on receipt once it is handed over. Give a reward for a purchase on this event and take it back if the order is no longer sold: a cancellation, a payment taken back or a handed over order returned to work all come here

A listener works in the same transaction as the order. If an error happens in the listener, the change of the order isn't saved either.

### Refuse an order

Suppose there is one mug left in stock, and two buyers click "Place the order" at the same time. Both still see the mug on the page, so the stock has to be checked once more, in a listener of `OrderTaken`. The second buyer has to be refused: throw an `OrderRefused` exception. The order isn't created, and the buyer sees the reason above the order form.

To keep both buyers from getting the same mug, check and reduce the stock with one query:

```php
#[AsEventListener]
public function take(OrderTaken $taken): void
{
    foreach ($taken->order->getItems() as $item) {
        $left = $this->em->getConnection()->executeStatement(
            'UPDATE stock_level SET quantity = quantity - :quantity WHERE variant_id = :variant AND quantity >= :quantity',
            ['quantity' => $item->getQuantity(), 'variant' => $item->getChosen()?->getId()],
        );
        if (0 === $left) {
            throw new OrderRefused(new Refusal(t('stock.refusal.short', ['name' => $item->title()])));
        }
    }
}
```

The same exception works in a listener of `OrderResumed` when the owner returns a cancelled order to work: the owner sees the reason on the order page.

If a late payment has returned the order to work, `OrderResumed::$byPayment` is `true`. For an order paid on OPOTOPO `OrderTaken::$byPayment` is `true`. Don't throw `OrderRefused` in these cases: the buyer has already paid, and the exception would undo the payment record or keep the order from appearing on the site. Take the product from stock even if the stock becomes negative.

### Return products to stock

A buyer has ordered three mugs, and the module has taken them from stock. If the order is cancelled, the mugs have to go back. To do this, save the ID of the order item and the number of pieces taken in a table of the module every time you take something from stock, and in a listener of `OrderCancelled` return as many pieces as this table says.

A buyer on OPOTOPO gets the money first, and the mugs reach the seller a few days later or get lost on the way. So if `$event->restocked` is `false` in `OrderCancelled`, put nothing back and keep the record. When a mug reaches the seller, `ItemsReturned` comes: put as many mugs back as `$event->quantities` says and take the same number off the record.

Don't take the quantity to return from the order. The owner may have started tracking stock when the order for three mugs had already been placed. The module took nothing from stock for that order, and after the cancellation there would be three extra mugs in stock.

## Listings on OPOTOPO

The `adzercms/opotopo` module puts the products of the shop on the OPOTOPO marketplace, the owner turns it on as described in ["Selling products on OPOTOPO"](../../opotopo/docs/guide.md). The shop itself sends the name, the price and the photos, each variant as a listing of its own. If your module keeps the characteristics of products, files for sale or 3D models, add them to the listing: implement `ListingDetails`.

For example, a module knows the volume of a mug and keeps the PDF of an embroidery pattern:

```php
public function details(array $products): array
{
    return [
        $mug->getId() => new Details(attributes: ['Volume' => 350, 'Dishwasher safe' => true]),
        $pattern->getId() => new Details(files: [Offers::positions($pattern)[0]->key() => [$pdf]]),
    ];
}
```

The method gets up to 100 products at once. Load the data for all of them with one query. The key of the array is the product ID, leave out products you have nothing to add to.

- `attributes` — the characteristics: the key is the name as in the OPOTOPO category, the value is a number, a string or `true`. Join several values with a comma, for example `red, blue`. OPOTOPO skips a name the category doesn't have, and refuses the listing if the value doesn't fit the characteristic
- `files` — what the buyer downloads after payment. The key is the position, that is `$offer->key()`, the value is a list of records that implement `AttachmentRecord`. The buyer gets a file under the name it was uploaded with. A product with files becomes one listing where the buyer chooses a variant. Name the files of every variant, a variant without files doesn't get into the listing
- `model` — a `Listing\Model3d` with the full address of a GLB file that opens without signing in. If the model lies on its side in the file, give the angles that put it upright in degrees: `roll`, `pitch` and `yaw`, as in the `orientation` attribute of `<model-viewer>`. OPOTOPO skips the model in a category that has no 3D models

If two modules name the same characteristic or both give a model, the listing gets the one from the module whose service has the higher priority.

### When the price or the stock changes

An edit of a product, a sale and an order with the `stock` module get to OPOTOPO within a minute. But suppose your own module counts the mugs in a warehouse and one of them has just been sold there. The shop doesn't know that, and the listing shows the old quantity for up to an hour, until the site compares all the products with OPOTOPO.

Tell the shop about the change, and the new quantity goes out within a minute. Dispatch the `OffersChanged` event with Symfony's `EventDispatcherInterface`:

```php
$this->events->dispatch(new OffersChanged([Offer::join($product, $variant)]));
```

`Offer::join()` takes the product ID and the variant ID, or `null` if the product has no variants. The event takes a list, so name all the positions you've changed at once. Dispatch it after you've written the new value to the database, and if you write in a transaction, then in the same transaction. Otherwise the site may send the old quantity.

You don't need the event after `Prices::recount()`: the shop dispatches it by itself for the products whose price has changed.

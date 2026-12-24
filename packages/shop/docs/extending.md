# Extending the shop

English | [Русский](extending.ru.md)

You can extend the `adzercms/shop` shop with a module of your own: add a filter to the catalog, a discount, fields to the product card, a way to pay. The code of the shop doesn't have to change for this.

How to create a module is described in the [Writing a module](../../../docs/module-development.md) guide. Then add `adzercms/shop` to its requirements and write a class with the interface you need, Symfony registers it by itself.

| What to do | Interface or class |
|---|---|
| A filter or an order of products in the catalog | [`Catalog\CatalogFilter`](#catalog-filters) |
| Your own price, a quantity limit, a ban on selling | [`Sale\SaleRule`](#sale-rules) |
| Fields in the product card of the admin panel | [`Form\ProductSection`](#product-card-of-the-admin-area) |
| Fields in the category form | [`Form\CategorySection`](#category-form-of-the-admin-area) |
| A block on the product, cart or order page | [`Place\Places`](#pages) |
| A watermark or other processing of photos | [`Photo\PhotoDisplay`](#product-photos) |
| A "Buy now" button | [`Checkout`](#checkout-past-the-cart) |
| A way to pay | [`Payment\PaymentWay`](#ways-of-payment) |
| An action after an order, a payment or a cancellation | [order events](#order-events) |

All names in the table are from the `AdzerCMS\Shop` namespace.

Keep the data of the module in its own tables that refer to a category, a product, a variant or an order item. Don't change the tables of the shop.

A complete example is the `adzercms/stock` module in `packages/stock`. It has a sale rule, a catalog filter, a section of the product card and listeners of the order events.

## Catalog filters

`CatalogFilter` adds a filter to the shop page and the category pages. The chosen value is kept in an address parameter, `key()` returns its name.

- `accept()` checks the value from the address. It gets the list of pages `$pages`: the key is the category ID, `0` is the shop page. Return a value for each page where the filter applies. The shop calls the method once for the open page and the links to nested categories
- `narrow()` adds conditions to the product query. The product is called `CatalogFilter::PRODUCT` in the query, the category `CatalogFilter::CATEGORY`. Start your own aliases and parameters with the key of the filter, and write conditions on your tables as subqueries, or products repeat in the list. To set the order of products, return a `CatalogOrder`. If several filters set an order, the one whose service has the lowest priority applies
- `panel()` returns the template with the filter fields, the page title and the list of chosen conditions. For each condition give the value that is left once the visitor removes it. Put the order field into a separate `order` template: a site design can place it apart from the filters

## Sale rules

`SaleRule` changes the terms of a sale: the price, the quantity limit, the item type in the receipt, the need for delivery. A rule can also forbid the sale, with a reason and a link for the buyer.

The `terms()` method gets all the positions of a page or of the cart at once and the signed-in user. Return `Terms` objects by `Offer::key()` and leave out positions with the usual terms. The product page, the cart and the checkout show the same.

If several rules apply to a position:

- the lowest quantity limit is taken
- delivery isn't needed if at least one rule says so
- the price, the refusal and the item type come from the rule whose service has the highest priority

## Product card of the admin area

`ProductSection` adds a section to the product page and fields to the rows of its variants.

- `key()` is the name of the section. Field names in the template start with it, read them with `ProductForm::input()` and `ProductForm::uploads()`
- `panel()` returns the title and the template of the section, `row` is the template of the variant fields
- `check()` returns errors by field names
- `save()` saves the data in the same transaction as the product. Variants come by the row numbers of the form
- `stored()` returns the data the section keeps for the product in a form suitable for `json_encode()`. If another administrator has changed it while the form was open, the shop doesn't let the form be saved over it. Read the data with a query to the table, not through entities related to variants: saving may remove a variant

## Category form of the admin area

`CategorySection` works the same way as the product section, only its fields are read with `CategoryForm::input()` and `CategoryForm::uploads()`. `save()` gets the category, a new one already has its ID.

## Pages

To put a block of your own on a page, add a module fragment at one of the `Places`:

- `PRODUCT` is the product page, `PRODUCT_AFTER` is below the product
- `PRODUCT_GALLERY` is a frame after the product photos. Pass `label`, the translatable name of the frame, and `thumbnail`, the address of a small picture or `null`, in the context: the gallery makes the frame button from them
- `PRODUCT_BUY` is next to the cart button in the product form
- `CART` is the cart page, `CART_HEAD` is the heading of a cart with products
- `ORDER` is the order page of the buyer, `ADMIN_ORDER` is the one in the admin panel
- `ADMIN_PRODUCTS` is the tabs of the product list in the admin panel

Interfaces from `AdzerCMS\Shop\Place` add data to product cards and lists. Each of them gets all the products of the page at once, so one database query is enough:

- `ProductCards` adds parts to the catalog cards
- `ProductRows` writes a note under the product name in the list of the admin panel, for example what it lacks to go on sale

`ProductSchema` adds to the JSON-LD markup of a product. It doesn't replace properties the shop has filled in.

There are ready-made parts of the shop for your templates:

- `@Shop/_cards.html.twig` draws the cards of `products`, `level` is the level of their headings. If a site design overrides this template, the cards change everywhere
- `@Shop/_buy.html.twig` draws the purchase of a card: the cart button, a link to choose a variant, or the reason why the product isn't sold. In a list pass it `offers`, or the sale rules are called for each product separately
- `shop_offers(products)` returns the positions of a product with prices and refusals by product ID
- `product.popular` is `true` for the best-selling products
- `cart_holds(offer.key)` shows whether the position is in the visitor's cart. You can use it to replace the button with a link to the cart
- `shop_item_products(items)` returns the products of order items with their photos by ID. Removed and hidden products aren't in the answer

## Product photos

`PhotoDisplay` shows a file of the module instead of a product photo, for example one with a watermark.

- `path()` gets the path of the original file and returns the path of the file to show
- `version()` returns the version of the processing, which is a part of the photo address. Browsers keep a photo for a year, so return a new version after you change the watermark. `null` leaves the photos unprocessed

While the processing is on, visitors can't get the original file: old addresses lead to the processed one. If several modules want to process photos, the one whose service has the highest priority applies.

In your template, `@Shop/_photo.html.twig` draws a photo:

- `file` is the photo, `alt` is its caption, `class` is an optional class
- `sizes` is the width of the place on the page for the attribute of the same name. The browser chooses the file size by it, and the shop creates the file at the first request
- `lazy: false` is for a photo on the first screen. The others load when the visitor scrolls to them

If you only need an address, `shop_photo(product.photo)` returns the address of the full photo, `shop_photo(product.photo, true)` returns it with the domain, and `shop_photo_thumbnail(product.photo)` returns the address of a thumbnail.

## Checkout past the cart

This is how to make a "Buy now" button, for example: the buyer fills in the usual order form, and their cart doesn't change.

Put the button at `Places::PRODUCT_BUY`. It is inside the product form, so the address in `formaction` gets `product`, `variant` and `quantity`. The controller of that address:

```php
$placed = $this->checkout->placed($request);
if (null !== $placed) {
    return $this->page->open($placed);
}

$line = $this->cart->pick($product, $variant, $quantity);
if ($line instanceof Refusal) {
    // back to the product page with the reason
}

$order = $request->isMethod('POST') ? $this->checkout->take($request, $user, [$line]) : [];
if (!\is_array($order)) {
    return $this->page->taken($order);
}

return $this->render('@MyModule/buy.html.twig', [
    'action' => $request->getRequestUri(),
] + $this->checkout->form([$line], $user, $request->isMethod('POST') ? $request->request : null, $order));
```

- `Checkout::placed()` finds the order if the buyer has sent the same form again. Call it first: the order may have taken the last product, and `pick()` would already refuse
- `Cart::pick()` checks the position by the rules of the cart but doesn't put it there
- `Checkout::take()` places the order and returns it. If the form has errors, it returns them by field names, and for a robot it returns `null`
- `Checkout::form()` prepares the variables of the `@Shop/_checkout.html.twig` template, `action` is the address the form is sent to
- `OrderPage::taken()` and `OrderPage::open()` take the buyer to the payment, or to the order page if there is nothing left to pay

Three more `Cart` methods work with the whole cart:

- `held()` returns quantities by position keys
- `read()` turns such a list into lines with prices and refusals, the cart doesn't change
- `join()` adds lines to the cart. If a position is already there, the larger quantity stays

## Ways of payment

`PaymentWay` adds a way to pay to the checkout. Payment online, from the balance and on receipt work in the shop through the same interface.

- `key()` is the name of the way, up to 16 characters, it is stored with the order
- `label()` is the name for the buyer and the owner
- `prepaid()` tells whether the order has to be paid before it is handed over. A way without prepayment isn't available if the cart has positions without delivery
- `choices()` returns the options for the checkout form. If this buyer can't use the way, return a `Refusal` with a reason and a link, and if the owner hasn't turned the way on, an empty list
- `pledge()` checks the entered data when the buyer places the order. `Pledge::of()` accepts the order, `Pledge::refused()` refuses it, `Pledge::mistyped()` returns errors by field names
- `cancel()` cancels the payment together with the order, more about it below

An option can add its own fields to the form. Name them by the key of the way, as in `voucher[code]`, and read them with `Purchase::input()`. The template gets the errors in the `refusals` variable.

If you need to write a document of your own together with the order, such as a bill, pass a function to `Pledge::of()`. It opens a transaction, calls `$write()`, which saves the order, and writes the document:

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

`waitUntil()` sets your own payment term instead of the term of the shop. If the way locks money first and that fails, return a refusal without calling `$write()`, and there is no order.

### Payment, cancellation and return

Use `Settlement` to tell the shop what happened to the payment. Call it in the same transaction where you change your document, and lock the document before the order.

- `pay()` marks the order as paid. If the order is cancelled or already paid, it returns `false`: return the money to the buyer. To restore a cancelled order instead, pass `true` as the second argument
- `refund()` is called after the money has been returned, a cancelled order can't go back to work after that
- `revoke()` takes the payment back, and the order awaits it again
- `lapse()` cancels an unpaid order, for example when your bill has expired. Orders past their payment term are cancelled by the shop itself, by the `adzercms:shop` job

After the transaction call `Orders::announce()`, it sends notifications to the buyer or the owner.

The shop calls `cancel()` of your way on every cancellation of an order. Cancel your document and call `$write()` in one transaction. If you have returned the money, call `$write(true)`, such a cancellation is final. The answer `false` means that the order can't be cancelled any more, don't return the money in this case. Return a `Cancellation` with messages for the owner: `returned` about the returned money, `reminder` about what is left to do by hand.

Two more interfaces are implemented if needed:

- `PaidFromPage` — the way has a payment page. The buyer gets there after the checkout and by the button on the order page
- `ClosedByReceipt` — a receipt is needed when the order is handed over. The way issues it at that moment and cancels it if the handover is cancelled

## Order events

Listen to events of the `AdzerCMS\Shop` namespace to do something together with an order:

- `OrderTaken` — the buyer has placed the order
- `OrderPaid` — the order is paid. If money has come for a cancelled order and it stays cancelled, there is no event
- `OrderCancelled` — the order is cancelled by the owner, by the way of payment or by an expired payment term
- `OrderResumed` — a cancelled order is back in work: the owner has changed its status, or a late payment has come. After a late payment `OrderPaid` comes too

An event comes before the transaction of the order ends, the order items already have IDs. If a listener throws an exception, the change of the order is undone.

To refuse an order, throw `OrderRefused` from a listener of `OrderTaken` or `OrderResumed`. The buyer sees the reason above the checkout form, the owner on the order page.

This is how to check something there may not be enough of for everyone, such as stock. A sale rule works earlier, and another buyer may have taken the product since. So reduce the stock in the listener with a conditional query:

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

Don't refuse after a late payment: the money has already been received, and `OrderRefused` would undo the payment itself. `OrderResumed::$byPayment` marks this case: take the product from stock even if there isn't enough.

Write how much each item has taken into your own table, and return that quantity on a cancellation. The order itself may hold a different one: for example, the owner started tracking stock after the order was placed.

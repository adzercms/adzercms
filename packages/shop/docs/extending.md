# Extending the shop

English | [Русский](extending.ru.md)

A module adds its own features to `adzercms/shop` through interfaces of the package: it requires the package and declares a service that implements an interface, the tag comes by itself. How to start a module is described in [Writing a module](../../../docs/module-development.md).

A module keeps its data in its own tables that refer to a category, a product, a variant or a position of an order. It doesn't change the tables of the shop.

The open module `adzercms/stock` tracks the stock through a sale rule, a catalog filter, a section of the product card and the order events: its code in `packages/stock` is a working example of all four.

## Catalog filters

`AdzerCMS\Shop\Catalog\CatalogFilter` narrows and orders the products of the shop page and of the category pages by one address parameter, named after `key()` of the filter.

- `accept()` brings the value of the parameter to what a page can apply. One call covers the open page and the links to the nested categories, the key `0` of `$pages` is the shop page. A page left out of the answer gets no value
- `narrow()` adds conditions to the query of active products. `CatalogFilter::PRODUCT` and `CatalogFilter::CATEGORY` are its aliases, aliases and parameters of your own start with the key of the filter. Put conditions on your tables into subqueries: a join would repeat products. A `CatalogOrder` in the answer orders the products; of several filters with an order the one with the lowest service priority wins
- `panel()` gives the template of the fields for the common filter form, the conditions in force with the value that is left without each of them, and a title for the page. The field of the order is a template of its own, `order`, with the same context: a site design puts it apart from the fields

## Sale rules

`AdzerCMS\Shop\Sale\SaleRule` decides on what terms a position is sold: the limit of the quantity, the price, a refusal with a link, the item of the receipt, a position without delivery. `terms()` gets all the positions of a product page, of a list of products or of the cart in one call together with the signed-in user and returns `Terms` by `Offer::key()`. The product page, the cart and the checkout follow the same decision.

Decisions of several rules add up: the lowest limit, no delivery if any rule says so, the price, the refusal and the item of the receipt from the rule with the highest service priority.

## Product card of the admin area

`AdzerCMS\Shop\Form\ProductSection` adds a section to the page of a product and fields to the rows of its variants. The fields are named under `key()` of the section, `ProductForm::input()` and `ProductForm::uploads()` read them. `check()` returns refusals by the names of the fields, `save()` runs in the transaction that saves the product and gets the variants by the numbers of their rows. `stored()` returns the values the section keeps for the product as data for `json_encode()`: when they change after the form was opened, the shop refuses to save the form over them. It reads rows, not entities of its variants: the save that follows may remove a variant.

## Category form of the admin area

`AdzerCMS\Shop\Form\CategorySection` adds a section to the form of a category in the same way: the fields under `key()`, `CategoryForm::input()` and `CategoryForm::uploads()`, refusals from `check()`, the kept values from `stored()`. `save()` runs in the transaction that saves the category and gets it, a new one with its ID.

## Pages

- `AdzerCMS\Shop\Place\Places` names the places for the fragments of modules: the product page, the frame after the product photos, the button of the cart in the product form, the heading of a cart with products, the cart page, the order page of the buyer and of the admin area, the tabs of the product list
- The context of a fragment at `Places::PRODUCT_GALLERY` carries `label`, the translatable name of the frame, and `thumbnail`, the address of a small picture or `null`: a site design with a gallery names the button of the frame with them
- `AdzerCMS\Shop\Place\ProductCards` gives parts of the catalog cards, one call for all the products of a page
- `AdzerCMS\Shop\Place\ProductRows` puts a note under the name of a product in the list of the admin area, for example what it lacks to go on sale, one call for all the products of a page
- `@Shop/_cards.html.twig` draws the cards of `products` in a block of your own, `level` is the level of their headings. A site design that overrides it changes the cards everywhere, `shop_offers(products)` gives it the positions of the products with their prices and refusals by the ID of a product, `product.popular` is the mark of a best seller
- `@Shop/_buy.html.twig` draws the purchase of a card: the button of the cart, the link to the variants, or the reason when none of the positions is sold. In a list pass it `offers`, the positions of the product from `shop_offers(products)`, otherwise it asks the sale rules for each product
- `cart_holds(offer.key)` tells a template whether the position is in the cart of the visitor: a site design offers the way to the cart in place of the button
- `shop_item_products(items)` gives a template the products of order items with their photos by the ID of a product, one call for all the items of a page. A product removed or hidden by the owner isn't among them
- `AdzerCMS\Shop\Place\ProductSchema` adds properties to the JSON-LD of a product and doesn't replace those of the shop

## Product photos

`AdzerCMS\Shop\Photo\PhotoDisplay` shows a file of the module in place of a product photo, for example with a watermark.

- `version()` names the current look of the photos and goes into their addresses. Browsers keep a photo for a year, so a change of the look needs a new version. `null` leaves the photos as they are
- `path()` gets the path of the original and returns the path of the file to show

While a module shows the photos, the shop doesn't give out the originals: an address with another version or without it leads to the current one. Of several modules with a version the one with the highest service priority acts.

A template draws a photo with `@Shop/_photo.html.twig`: `file` is the photo, `alt` is its caption, `sizes` is the width of its place in the page for the `sizes` attribute, `class` is optional. The browser takes the file of the nearest width, the shop makes it from the shown photo by the first request. A photo loads as the page is scrolled to it, `lazy: false` loads the one on the first screen at once.

The address of a whole photo comes from `shop_photo(product.photo)`, `shop_photo(product.photo, true)` gives it with the host of the site, `shop_photo_thumbnail(product.photo)` is the address of a thumbnail.

## Checkout past the cart

A module sells positions of its own choice with the checkout form of the shop, the cart of the visitor stays as it is. A button at `Places::PRODUCT_BUY` stands in the product form: its `formaction` gets `product`, `variant` and `quantity`.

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

- `Cart::pick()` chooses a position by the same rules as the cart and doesn't write it down
- `Cart::held()` gives the quantities of the cart by the keys of positions, `Cart::read()` turns such a list into lines with prices and refusals without writing it down, `Cart::join()` puts lines into the cart and keeps the larger quantity of a position already there
- `Checkout::form()` gives the variables of `@Shop/_checkout.html.twig`, `action` is the address that takes the form
- `Checkout::take()` returns the order, refusals by the names of the fields, or `null` for a robot
- `Checkout::placed()` finds the order this form has already placed: ask it before choosing the position, the order may have taken the last one
- `AdzerCMS\Shop\OrderPage` leads the buyer on: `taken()` after a new order, `open()` to an order placed before, both to its payment while it's awaited

## Ways of payment

`AdzerCMS\Shop\Payment\PaymentWay` is a way to pay for an order. The shop pays online, from the balance and on receipt through the same interface.

- `key()` is stored with the order, up to 16 characters
- `prepaid()` tells that the order awaits payment. A way without prepayment is closed to a cart with positions without delivery
- `choices()` returns the options of the checkout, a `Refusal` with a link when this buyer can't use the way, or an empty list when the owner hasn't turned it on. An option can bring a template with fields of its own: name them under the key of the way, as in `voucher[code]`, `Purchase::input()` reads them. The template gets `refusals` next to its context
- `pledge()` decides on the entered data once the buyer places the order: `Pledge::refused()` is a refusal of the way, `Pledge::mistyped()` gives refusals by the names of the fields, `Pledge::of()` accepts the order

`Pledge::of()` can take a step that leads the transaction. Its second argument writes the order, `OrderTaken` included, so the step opens a transaction, calls it and writes its own data next to the order:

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

A step that locks money does it before writing the order: if it returns a refusal without the call, there is no order. `waitUntil()` replaces the payment term of the shop.

### Payment, cancellation and return

`AdzerCMS\Shop\Settlement` moves an order from state to state. Call it inside the transaction that changes your own payment document, and lock that document before the order:

- `pay()` marks the order as paid and dispatches `OrderPaid`. For a cancelled or an already paid order it returns `false`: return the money. Pass `true` as the second argument to bring a cancelled order back instead
- `refund()` makes the cancellation of an order final after you've returned its money
- `revoke()` takes the payment back, the order awaits it again
- `lapse()` cancels an order that still awaits payment, for example when your document has expired. The `adzercms:shop` job calls it for orders past their payment term

After the transaction call `AdzerCMS\Shop\Orders::announce()`: the state of the order decides who gets a notice.

`cancel()` of the way runs whoever starts the cancellation, the shop or your module. Cancel your document and call `$write()` in one transaction. It returns `false` when the order can't be cancelled any more, and then there's nothing to return. If you've returned the money, pass `true`: such a cancellation is final. `Cancellation` carries the messages for the owner, `returned` about the returned money and `reminder` about what is left to do by hand.

Two more interfaces extend a way of payment:

- `PaidFromPage` gives an address where an awaiting order is paid: the buyer goes there after the checkout and by the button of the order page
- `ClosedByReceipt` closes an order that is handed over with a receipt and takes the closing back

## Order events

Events of the `AdzerCMS\Shop` namespace are dispatched in the transaction of the order, its positions already have their IDs. An exception in a listener rolls the change back.

- `OrderTaken` — the buyer has placed the order
- `OrderPaid` — the order is paid. Payment of an order that stays cancelled dispatches nothing
- `OrderCancelled` — the order is cancelled by the owner, by the way of payment or past its payment term, once per cancellation
- `OrderResumed` — a cancelled order is back in work: the owner has changed its status, or a late payment has brought it back. In the second case `OrderPaid` follows

A listener of `OrderTaken` or `OrderResumed` refuses the order with `OrderRefused`: the buyer sees the reason above the checkout form, the owner on the order page. A sale rule decides before the transaction, so a module that shares something out, such as the stock, checks it once more in the listener by a conditional update:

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

A late payment brings the order back without asking: the money is already received, and `OrderResumed::$byPayment` is `true`. Write what the order takes even if less is left. `OrderRefused` is an error here, like any other exception, and rolls the payment of the order back.

Return on a cancellation what the order took, not what it holds: the owner may have started counting the product after the order. Keep the quantity taken by each position in a table of your own.

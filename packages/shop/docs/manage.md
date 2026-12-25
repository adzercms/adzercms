# Running the shop

English | [Русский](manage.ru.md)

How to work with an online shop on AdzerCMS once it is [started](guide.md): orders, returns, stock, the catalog and revenue. You don't have to be a programmer or have any other special skills, access to the admin area of the site is enough.

## Fulfil an order

Open the order in "Orders", choose a status and press "Save":

- "In progress": you are packing or delivering the order
- "Done": the buyer has the products. If your site issues receipts, this status sends the receipt for the handed-over products, so don't set it in advance

![The page of an order with the buyer, the products and the payment, the status field is outlined](images/en/order.png)

Don't pack the orders on the "Awaiting payment" tab. Once paid, an order moves to the "New" tab.

The site doesn't write to the buyer about "In progress" and "Done". When an order is ready for pickup, call the buyer.

## Cancel an order and return the money

Choose "Cancelled" and press "Save". The products go back to the stock, and the buyer gets a letter. The money goes back the way it came:

- through YooKassa or T-Bank: the site returns it
- from the balance: the site puts it back on the balance at once
- by transfer or on receipt: return it yourself

If the site reminds you of a return receipt, issue it on your cash register.

To take a cancelled order back into work, choose another status. This doesn't work once the site has returned the money or somebody else has bought the products.

## Sell sizes, colors and volumes

A 250 ml mug for ₽900 and a 400 ml mug for ₽1,200 are one product with two variants. Type them in "Variants" on the page of the product and save.

![The Variants section: 250 ml for 900 and 400 ml for 1200](images/en/variants.png)

The catalog shows "from ₽900", and the buyer chooses the variant on the page of the product.

![The choice between 250 ml and 400 ml on the page of the product](images/en/choice.png)

- When you save variants, the site clears the common price and barcode of the product: each variant has its own
- To remove a variant, clear its name and price and save

## Count the stock

You need the "Shop stock" module. On the page of the product check "Track the quantity", type how many pieces you have and save. In a product with variants, type the quantity of each.

![The Stock section: Track the quantity is on, the quantity is 5](images/en/stock.png)

- An order takes its products from the stock at once, even before the payment. A cancelled order puts them back
- When nothing is left, the site shows "Out of stock", and the product can't be ordered
- When new goods arrive, type how many pieces you have now. If somebody buys the product while you are typing, the site takes that sale into account
- A quantity below zero means you have sold more than you had: −2 is two pieces short. Buy them in or cancel the order. This happens when the last piece is bought on the site and on OPOTOPO at the same time, or when you credit a transfer for an order that is already cancelled
- Without the checkbox the product sells without a limit. If you uncheck it, the site forgets the quantity

## Put the catalog in order

- To change the order of products or categories, drag a row in the list. A product moves within its category
- To make a subcategory, choose the parent category in "Inside category"
- If the name of a category is long, fill in "Short name": the link above the products shows it
- To take a product off the site, uncheck "Active". The description, the photos and the price stay
- To delete a product, press "Delete". The product moves to the "Deleted" tab, where you can restore it or delete it for good. Check "Active" again after "Restore". A product can't be deleted for good while it is in an order that isn't cancelled
- To delete a category, first move or delete its subcategories and products, the ones on the "Deleted" tab too

The site itself puts the "Popular" mark on the best sellers of the last year and updates it every night.

## See the revenue

The first page of the admin area shows "Revenue today" and "Revenue this month". Press either tile: the "Sales" tab has a chart by day and the products by revenue for a month, a year or your own dates.

An order gets into the revenue when the money is yours:

- paid online or from the balance: on the day of the payment
- paid on receipt: on the day you set "Done"

A cancelled order leaves the revenue. The price of delivery is in the revenue, but not in the sums of the products.

## Announce products in Telegram, MAX and VK

Connect a channel by the guide ["Posting products in Telegram, MAX and VK"](../../posts/docs/guide.md). When you add a product and make it active, a post with its photos, description and link comes out in the channel.

If you don't want a post about a product, uncheck "Publish in channels" on its page before you make it active.

## Sell on OPOTOPO

[Connect the marketplace](../../opotopo/docs/guide.md) and fill in the page of the product:

- "Brand"
- "Barcode": the digits under the bars. With a mistake in them the site doesn't save the product
- "Package": the weight and the three dimensions of the packed product, OPOTOPO needs them for delivery. A variant with empty fields takes the package of the product
- "TN VED or OKPD 2 code", if an organization sells and the code of the [category](../../opotopo/docs/guide.md#set-up-payment-and-delivery) doesn't fit the product

## What the shop doesn't have

A developer can add it, for example a filter of your own in the catalog: [Extending the shop](extending.md).

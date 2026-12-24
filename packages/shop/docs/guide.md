# Online shop

English | [Русский](guide.ru.md)

How to start an online shop on an AdzerCMS site. You don't have to be a programmer or have any other special skills, access to the admin area of the site is enough.

## Install the modules

1. Open "Extensions" in the admin area, find "Online shop" and press "Install". If the site asks whether to go on with a version that isn't verified, press "Yes".
2. If the site should count the stock, install "Shop stock" the same way.

The installation starts within a minute, the "Operations" tab shows its progress. After it the menu of the admin area has "Products" and "Orders", and the header of the site has "Shop" and "Cart".

To open the catalog on the home page of the site, choose "Shop" in "Settings" → "General" → "Home page of the site".

## Add a product

1. In "Products" open the "Categories" tab, press "+ Category", type a name and save. Every product belongs to a category.
2. On the "Products" tab press "+ Product", choose the category, type the name and the price, press "Create". The page of the product opens.
3. Type a description and add photos with "Choose files": JPEG, PNG or WebP, several at once if you like. The catalog shows the first photo. Drag the photos to change their order.
4. Check "Active" and press "Save". The product appears in the catalog, and the "On the site" button opens its page.

## Start taking orders

The shop takes orders when at least one way to receive them and one way to pay are on. Both are in "Settings" → "Online shop", the "Settings" button of the "Orders" section leads there too.

Ways to receive an order:

- "Pickup": type the address and the opening hours in "Pickup points". Without an address the site doesn't offer pickup
- "Delivery": the buyer types an address in the order form. The site adds "Delivery price" to every order with delivery, an empty field makes delivery free

Ways to pay:

- "Payment on receipt" needs no other settings
- "Online payment" needs a module that takes the money. Only one works at a time:
  - "YooKassa" or "T-Bank": the buyer pays by card or by QR code. Enter the keys in "Settings", in the "Integrations" group. "Getting access" on the same page tells you where to get them
  - "Payment by transfer": the buyer sends the money to the card or the phone number from the settings of this module. When the money comes, press "Credit" in "Transfer payments"
- "Payment from the balance" needs the "User balance" module. Turn on "Buyers register themselves" as well: only a signed-in buyer has a balance. If the balance is less than the total and online payment is on, the buyer pays the rest online

The site cancels an order with online payment that isn't paid in time. Set the number of days in "Order payment term, days", an empty field means 3 days.

## Place a test order

1. Open the product on the site, press "Add to cart" and go to "Cart".
2. Type a name, a phone number and your email address, choose how to receive the order and how to pay, press "Place the order". The page of the order opens, with online payment the payment page comes first.
3. Check the admin area: the menu shows the number of new orders next to "Orders", and every administrator gets a notice. An order with online payment appears there after the payment.
4. Check your mail: the site writes to the buyer when an order is placed, paid and cancelled. If there is no letter, set up the [mail server](../../../docs/installation.md#first-settings).
5. [Cancel](#cancel-an-order-and-return-the-money) the test order.

## Fulfil an order

Open the order in "Orders": the page has the phone number of the buyer, the products, the address, the way of payment and the comment. Choose a status and press "Save":

- "In progress": you are packing or delivering the order
- "Done": the buyer has the products. If your site issues receipts, this status sends the receipt for the handed-over products, so don't set it in advance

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

A T-shirt in size S for 900 ₽ and in size M for 950 ₽ is one product with two variants. In "Variants" on the page of the product type "S" and 900 in the first row, "M" and 950 in the second, and save. The catalog shows "from 900 ₽", and the buyer chooses the size on the page of the product.

- When you save variants, the site clears the common price and barcode of the product: each variant has its own
- If three empty rows are not enough, save the product, and three more appear
- To remove a variant, clear its name and price and save

## Count the stock

You need the "Shop stock" module. On the page of the product check "Track the quantity", type how many pieces you have and save. In a product with variants, type the quantity of each.

- An order takes its products from the stock at once, even before the payment. A cancelled order puts them back
- When nothing is left, the site shows "Out of stock", and the product can't be ordered
- When new goods arrive, type how many pieces you have now. The sales made meanwhile are not lost: you saw 5, typed 10, a buyer ordered 2 in between, and the site saves 8
- A quantity below zero shows how many pieces you need to buy in. This happens when you credit a transfer for an order that was cancelled as overdue and whose product somebody else has bought, or when the last piece is bought on the site and on OPOTOPO at the same time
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

An order paid online or from the balance counts on the day of the payment, an order paid on receipt on the day you set "Done". A cancelled order leaves the revenue. The price of delivery is in the revenue, but not in the sums of the products.

## Announce products in Telegram, MAX and VK

1. Install the module of your channel: "Telegram channel", "MAX channel" or "VK community".
2. [Connect the channel](../../posts/docs/guide.md#connect-a-channel).
3. Add a product and make it active. A post with its photos, description and link comes out in the channel.

If you don't want a post about a product, uncheck "Publish in channels" on its page before you make it active.

## Sell on OPOTOPO

[Connect the marketplace](../../../docs/modules.md#sell-on-opotopo) and fill in the page of the product:

- "Brand"
- "Barcode": the digits under the bars. With a mistake in them the site doesn't save the product
- "Package": the weight and the three dimensions of the packed product, OPOTOPO needs them for delivery. A variant with empty fields takes the package of the product

## If something doesn't work

- The cart says "The shop takes no orders now". The same line names what is off: a way of receipt or a way of payment. If pickup is on, check that it has an address
- Online payment is on, but the buyer doesn't see it. Check that a module that takes the money is installed and that its settings have the keys
- The product is not on the site. Check "Active" on its page
- Modules are not installed, unpaid orders are not cancelled. The [scheduler](../../../docs/installation.md#scheduler) doesn't run on the server. Pass this link to the person who set the site up

A developer can add what the shop doesn't have, for example a filter of your own: [Extending the shop](extending.md).

# Online shop: a guide for the owner

English | [Русский](guide.ru.md)

This guide is for the owner of a site and for the person who runs the shop every day. No programming is needed, everything is done in the admin area. Go through the sections in order, and you will have a working shop: a buyer picks a product on the site and places an order, you get a notice and hand the purchase over.

## Add the shop

1. Open "Extensions" in the admin area and install the "Online shop" module.
2. If you want the site to count how many pieces are left, install "Shop stock" as well.
3. Make sure that the [scheduler](../../../docs/installation.md#scheduler) runs on the server. The scheduler installs modules from the admin area, and later it cancels the orders that buyers have not paid for in time.

You can also install the modules [from the console](../../../docs/modules.md#enable-a-module).

"Products" and "Orders" appear in the menu of the admin area, and the links "Shop" and "Cart" appear at the top of the site.

If your whole site is a shop, make the catalog its home page. Open "Settings", then "General", choose "Shop" in the "Home page of the site" field and save. Now a buyer sees the products as soon as the site opens. The old links to the shop keep working: the site opens the home page for them.

## Start taking orders

Right after the installation nobody can place an order: the buyer sees "The shop takes no orders now" in the cart. The site does not know yet how you hand products over and how you take money. Turn on at least one way to receive an order and at least one way to pay.

Open "Settings" and choose "Online shop" in the "Modules" list.

How the buyer receives the order:

- "Pickup": the buyer comes for the order. Type the address and the opening hours in "Pickup points" below, for example "100 Main Street" and "Mon–Sat 10:00–20:00". While there is no address, the buyer is not offered pickup. After you save the filled rows, new empty rows appear under them
- "Delivery": the buyer types an address in the order form. In "Delivery price" set one price for all orders, for example 300. The site adds these 300 ₽ to the total of the order. If you leave the field empty, delivery is free

How the buyer pays:

- "Payment on receipt": the buyer gives the money to you or to the courier. This way needs no other settings
- "Online payment": the buyer pays on the site. First install the "Online payments" module and one of the modules that take money: "YooKassa", "T-Bank" or "Payment by transfer". Enter the keys of YooKassa or T-Bank in "Settings", in the "Integrations" group. The same page tells you step by step where to get the keys. With "Payment by transfer" the buyer sends the money to your card or phone number, and you check that the money has come and press "Credit" in the "Transfer payments" section
- "Payment from the balance": the buyer tops up an account on the site beforehand and spends this money. This way needs the "User balance" module. Only a buyer who has signed in can pay from the balance, so turn on "Buyers register themselves" too. If online payment is on as well and the balance is less than the total of the order, the buyer can pay a part from the balance and the rest online. The part leaves the balance as soon as the order is placed

"Order payment term, days" is how long the site waits for the money of an order with online payment. If the field is empty, the site waits for 3 days and then cancels the order.

## Add a product

A product always belongs to a category, so begin with the category.

1. In "Products" open the "Categories" tab and press "+ Category". Name the category, for example, "Clothes". To make a subcategory "T-shirts", add one more category and choose "Clothes" in the "Inside category" field.
2. On the "Products" tab press "+ Product", choose the category, type the name and the price. The page of the product opens. Nobody sees the product on the site yet.
3. Add a description and photos. JPEG, PNG and WebP files are accepted, and you can choose several files at once. The first photo is the main one, the buyer sees it in the catalog. To make another photo the main one, drag it to the first place.
4. Check "Active" and press "Save". The product appears on the site, and the "On the site" button at the top of the page shows the product as the buyer sees it.

To take a product off the site for a while, uncheck "Active". The description, the photos and the price are kept.

The "Delete" button takes the product off both the site and your list. If you deleted it by mistake, open the "Deleted" tab and press "Restore". The product comes back with its description, photos and variants, and all you have to do is mark it active. On the same tab you can delete a product for good. A product that is in orders can't be deleted for good until those orders are cancelled.

If you announce new products in Telegram, MAX or VK, install the "Posts in channels" module and connect your channel. The page of a new product then has the "Publish in channels" checkbox, already checked. When the product appears on the site, a post with its photos, description and link comes out in the channel.

Products go on the site in the same order as in your list. To change the order, drag a row within its category. The site does not delete a category that has products or subcategories: move or delete them first. The products on the "Deleted" tab keep their category too, until you delete them for good.

The site shows links to the categories above the products. If all the products are inside one category, for example "Clothes", the buyer sees the links to its subcategories instead: "T-shirts", "Trousers". If the name of a category is long, fill in its "Short name": the link shows it, and the page of the category keeps the full name.

Once a day the site counts the sales of the last year and marks the best-selling products as "Popular".

### Sizes, colors and volumes

Suppose a T-shirt costs 900 ₽ in size S and 950 ₽ in size M. You don't need two products for that, these are two variants of one product.

In "Variants" on the page of the product type "S" and 900 in the first row, "M" and 950 in the second one. The buyer sees "from 900 ₽" in the catalog and chooses the size on the page of the product.

- A product with variants needs no price and no barcode of its own, and the site erases them when you save the product. Type the barcode in the row of each variant
- There are always three empty rows. If you need more variants, save the product, and three more rows appear
- To remove a variant, erase its name and price and save the product

### Brand, barcode and package

You can leave these fields empty. Fill them in if you also sell your products [on OPOTOPO](../../../docs/modules.md#sell-on-opotopo): the site puts them in the listing.

- "Barcode" is the 8, 12, 13 or 14 digits under the bars. OPOTOPO finds the product in its directory by them. If one digit is wrong, the site does not save the product and asks you to check the barcode
- "Package" is the weight of the product packed for shipping and the dimensions of the package. Press the word "Package" under the "Active" checkbox and fill in all four fields. Without them OPOTOPO doesn't offer the buyer delivery by a carrier

Suppose a T-shirt of any size goes in the same bag, and a set of three T-shirts needs a box. Type the weight and the dimensions of the bag for the product. The variants show them in gray, and the site takes them for every variant with empty fields. Fill in "Package" only for the variant "Set of 3".

## Count the stock

Without counting, a buyer can order any quantity, even when you have nothing left. To prevent this, check "Track the quantity" on the page of the product and type how many pieces you have. For a product with variants, type the quantity of each variant. The checkbox is there only if the "Shop stock" module is installed.

Suppose you have 3 T-shirts of size M:

1. Anna orders two. The site subtracts them at once, although Anna has not paid yet, and one T-shirt is left.
2. Peter sees that size M is available, but the site doesn't let Peter order more than one T-shirt. After Peter orders the last one, the site shows "Out of stock" next to size M, and nobody can choose it.
3. You cancel Anna's order, and two T-shirts are on sale again.

When new goods arrive, type how many pieces you have now and save the product. The shop can keep selling meanwhile. For example, you opened the page of the product and saw 5. You typed 10, because 5 more pieces had arrived, and while you were typing, a buyer ordered 2. The site saves 8, not 10.

The quantity can go below zero, for example to −1. This happens when an order was cancelled because its payment term had passed, another buyer bought the product, and then you credited a transfer for the first order. The site takes this order back into work, because you already have the money. The number below zero shows how many pieces you need to buy in.

Products without "Track the quantity" are sold without a limit. If you uncheck it, the site forgets the quantity you typed.

## What the buyer sees

1. The buyer chooses a product and presses "Add to cart".
2. In the cart the buyer changes the quantity and the variant, types a name and a phone number, and chooses how to receive the order and how to pay. The buyer doesn't have to sign in. A product can be unchecked: it stays in the cart and doesn't get into this order.
3. The buyer presses "Place the order" and gets to the page of the order. With online payment, the payment opens first.

If the buyer has given an email address, the site sends a letter with a link to the page of the order, and writes again when the order is paid or cancelled. For the letters to go out, set up the mail server in "Settings", "Mail and notices".

With "Buyers register themselves" on, a buyer can create an account. The orders placed after signing in are listed there in the "Orders" section.

## Work with orders

The site sends a notice of a new order to all administrators. If the order is paid online, the notice comes after the payment. The number next to "Orders" in the menu shows how many new orders are waiting for you.

Open an order. Its page has the phone number and the email address of the buyer, the list of products, the address, the way of payment and the comment. When something happens to the order, choose a new status and press "Save":

- "New": the order has come, nobody has started on it
- "In progress": you are packing or delivering the order
- "Done": the buyer has received the products. Don't set this status in advance: if the order was paid for on the site and the site sends receipts to buyers, a receipt for the handed-over products may go out at this moment
- "Cancelled": there will be no purchase

The site itself sets the status "Awaiting payment" when the buyer has chosen online payment and has not paid yet. After the payment the site makes the order new. Until then the order stays on the "Awaiting payment" tab, and it is too early to pack it. If the payment has not gone through, the list says why under the status: "Payment declined" or "Payment deadline passed".

The site doesn't write to the buyer when you set "In progress" or "Done". When the order is ready for pickup, call the buyer.

To see everything a buyer has ordered after signing in, open "Users", choose the buyer and go to the "Orders" tab.

If the support module `adzercms/support` is installed too, a signed-in buyer presses "Contact us" on the page of the order and writes to you. The tickets about an order are listed on its page in the admin area, press one to answer.

## See how much you have sold

Open the first page of the admin panel. The tiles at the top show the revenue of today and of the current month, with the number of orders under each. Press a tile to get to the "Sales" tab. There you choose a month, a year or your own dates and see:

- the revenue of the period and a chart by day. Point at a day on the chart to see its sum
- the products, the ones that have brought the most money first. Press a product to open its page

An order paid online or from the balance counts on the day of the payment. An order paid on receipt counts on the day you set "Done". So if a buyer orders a mug on Friday and picks it up on Monday, the money is in the revenue of Monday. When you cancel an order, its sum leaves the revenue. The price of delivery is in the revenue, but not in the sum of the products.

## Cancel an order and return the money

Open the order, choose "Cancelled" and save. What happens to the money depends on how the buyer paid:

- On receipt: if the buyer has not paid yet, there is nothing to return. If the buyer has paid, return the money yourself
- Through YooKassa or T-Bank: the site returns the whole sum the same way the buyer paid
- By transfer: the site can't send money from your card. The site shows the sum, and you transfer it to the buyer
- From the balance: the money returns to the balance of the buyer at once. If the buyer has already got a receipt for the products, the site reminds you to issue a return receipt on your cash register
- Partly from the balance and partly online: each part returns its own way. If the buyer doesn't pay the rest in time, the site cancels the order and returns the part to the balance itself

When the order is cancelled, the site adds its products back to the stock and sends the buyer a letter.

You can take a cancelled order back into work until the site has returned the money for it. After the return the status doesn't change any more, and the buyer has to place a new order. If somebody else has already bought the products of the cancelled order, the site says "there are fewer left than in the order" and the order stays cancelled.

## If something doesn't work

- The buyer sees "The shop takes no orders now". The same line says what is missing: a way of receipt or a way of payment. Turn it on in the settings of the shop. If pickup is on, check that an address is typed
- Online payment is on, but the buyer is not offered it. No module that takes money is installed, or its settings have no keys
- A product is not on the site. "Active" is not checked on the page of the product
- Unpaid orders are not cancelled, modules are not installed. The [scheduler](../../../docs/installation.md#scheduler) doesn't run
- The buyer has not got a letter. Check that the order has an email address and that the mail server is set up

A module can add what the shop itself doesn't have, for example discounts or a filter of your own. The guide for a developer is [Extending the shop](extending.md).

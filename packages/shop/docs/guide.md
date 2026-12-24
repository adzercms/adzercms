# Starting an online shop

English | [Русский](guide.ru.md)

How to start an online shop on an AdzerCMS site. You don't have to be a programmer or have any other special skills, access to the admin area of the site is enough.

## Install the modules

1. Open "Extensions" in the admin area, find "Online shop" and press "Install". If the site asks whether to go on with a version that isn't verified, press "Yes".

   ![The Extensions section with the Online shop module, the Install button is outlined](images/en/install.png)

2. If the site should count the stock, install "Shop stock" the same way.

The installation starts within a minute, the "Operations" tab shows its progress. After it the menu of the admin area has "Products" and "Orders", and the header of the site has "Shop" and "Cart".

To open the catalog on the home page of the site, choose "Shop" in "Settings" → "General" → "Home page of the site".

## Add a product

1. In "Products" open the "Categories" tab, press "+ Category", type a name and save. Every product belongs to a category.
2. On the "Products" tab press "+ Product", choose the category, type the name and the price, press "Create". The page of the product opens.

   ![The New product window with the category, the name and the price, the Create button is outlined](images/en/new-product.png)

3. Type a description and add photos with "Choose files": JPEG, PNG or WebP, several at once if you like. Each photo opens in a window: frame the part to keep and press "Crop", or press "Keep as is". The catalog shows the first photo, drag the photos to change their order.
4. Check "Active" and press "Save" at the bottom of the page.

   ![The page of the product with its description, the Active checkbox is outlined](images/en/product.png)

The product appears in the catalog, and the "On the site" button opens its page.

![The catalog on the site: the card of the product with its photo, price and the Add to cart button](images/en/catalog.png)

## Start taking orders

Open "Settings" → "Online shop" and turn on at least one way to receive an order and one way to pay. Without them the shop takes no orders.

![The settings of the shop: Pickup with an address and opening hours and Payment on receipt are on](images/en/settings.png)

Ways to receive an order:

- "Pickup": type the address and the opening hours in "Pickup points". Without an address the site doesn't offer pickup
- "Delivery": the buyer types an address in the order form. The site adds "Delivery price" to every order with delivery, an empty field makes delivery free

Ways to pay:

| How the buyer pays | Which module to install | What to turn on |
|---|---|---|
| On receipt | none | "Payment on receipt" |
| By card or by QR code | "YooKassa" or "T-Bank" | "Online payment" |
| By a transfer to your card or phone number | "Payment by transfer" | "Online payment" |
| From the balance on the site | "User balance" | "Payment from the balance" and "Users sign up themselves" in "Settings" → "General" |

- Only one of "YooKassa", "T-Bank" and "Payment by transfer" works at a time
- Enter the keys of YooKassa or T-Bank, the card and the phone number for transfers in "Settings", in the "Integrations" group. "Getting access" on the same page tells you where to get the keys
- When a transfer comes, press "Credit" in "Transfer payments"
- If the balance is less than the total and online payment is on, the buyer pays the rest online

The site cancels an order with online payment that isn't paid in time. Set the number of days in "Order payment term, days", an empty field means 3 days.

## Place a test order

1. Open the product on the site, press "Add to cart" and go to "Cart".
2. Type a name, a phone number and your email address, choose how to receive the order and how to pay, press "Place the order". The page of the order opens, with online payment the payment page comes first.

   ![The order form in the cart: name, phone, email, pickup point and payment, the Place the order button is outlined](images/en/checkout.png)

3. Check the admin area: the menu shows the number of new orders next to "Orders", and every administrator gets a notice. An order with online payment appears there after the payment.

   ![The Orders section with the new order, the number of new orders in the menu is outlined](images/en/orders.png)

4. Check your mail: the site writes to the buyer when an order is placed, paid and cancelled. If there is no letter, set up the [mail server](../../../docs/installation.md#first-settings).
5. Open the order, choose "Cancelled" and press "Save".

The shop is ready. How to fulfil and cancel orders, count the stock and keep the catalog is in [Running the shop](manage.md).

## If something doesn't work

- The cart says "The shop takes no orders now". The same line names what is off: a way of receipt or a way of payment. If pickup is on, check that it has an address
- Online payment is on, but the buyer doesn't see it. Check that a payment module is installed and that its settings have the keys
- The product is not on the site. Check "Active" on its page
- Modules are not installed, unpaid orders are not cancelled. The [scheduler](../../../docs/maintenance.md#scheduler) doesn't run on the server. Pass this link to the person who set the site up

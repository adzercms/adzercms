# Running sales on OPOTOPO

English | [Русский](manage.ru.md)

How to work with orders and listings on OPOTOPO after the site is [connected](guide.md). You don't have to be a programmer or have any other special skills, access to the admin area of the site is enough.

## Fulfil an order

When a buyer pays for a product on OPOTOPO, the order appears in "Orders", and the administrators get a message. In the "Payment" column such an order has "OPOTOPO". If the site was down at that moment, the order appears within an hour after the site is up again.

Open the order. In place of the list of statuses it has buttons, and "Ship by" shows the deadline:

![An OPOTOPO order: the deadline, the buttons Hand over for delivery, Open on OPOTOPO and Cancel the order](images/en/order.png)

- You deliver the product yourself. Press "Hand over for delivery" and enter the tracking number
- The buyer has chosen a carrier. Press "Hand over for delivery" and choose the point you will take the parcel to, or a courier. If the parcel is packed another way than the listing says, enter its weight and dimensions. After that the order has "Label" and "Waybill", print them
- The buyer collects the product. Press "Ready for pickup", and OPOTOPO sends the buyer a code. When the buyer comes, press "Hand over by code" and enter the code. Give the product only after the code is accepted: that is when the bank charges the payment

The status of the order on the site changes together with the status on OPOTOPO.

OPOTOPO takes the money, issues the receipt and writes to the buyer. The site does none of this for such an order.

## Cancel an order and take a return

To cancel an order, press "Cancel the order" and write the reason. OPOTOPO returns the money to the buyer. A cancelled order can't be resumed.

A return is processed on OPOTOPO. When it returns the money to the buyer, the product in the order gets the mark "returned" with the number of pieces, and if the money for everything is returned, the order becomes cancelled. The pieces go back in stock when the product has come to you. The site doesn't put a product lost on the way back in stock.

## Stock on the site and on OPOTOPO

With the "Shop stock" module the site takes the products sold on OPOTOPO off the stock, and the listings show the same quantity. When the product is sold out, its listing stays, and buyers see that the product is out of stock.

Say one mug is left, and two people buy it at the same time: one on the site, the other on OPOTOPO. Both orders stay, and the quantity in the product becomes −1: you're one mug short.

If you don't count the stock of a product, it is always in stock on OPOTOPO, and its listing shows no quantity.

## What the site changes in the listings

Edit a product on the site, its listing follows:

- A new price, description or photo, the start and the end of a sale and a purchase get to OPOTOPO within a minute
- A new name or code of a category gets there within an hour
- If you delete the product or uncheck "Active", the listing goes to the archive

What a listing is made of:

- The price is the same as on the site, with the sale discount
- The first 10 photos, without the watermark of the site: OPOTOPO doesn't publish photos with a watermark
- Each variant is a listing of its own: "T-shirt, S" and "T-shirt, M". Variants of a digital product are in one listing, OPOTOPO gives the files to the buyer after payment
- The [brand, the barcode, the package and the TN VED or OKPD 2 code](../../shop/docs/manage.md#sell-on-opotopo) from the page of the product
- The characteristics, if the shop has a module for them. OPOTOPO finds a characteristic by its name
- The 3D model of the product, if the shop has a module for it

A brand, characteristics and a 3D model that the OPOTOPO category doesn't have don't get into the listing. The "Listed on OPOTOPO with remarks" table in "Settings" → "OPOTOPO" shows such products. Name the characteristic the way it is named on OPOTOPO or choose another category there.

## If OPOTOPO refuses a product

The product and the reason are in "Settings" → "OPOTOPO", in the "Refused by OPOTOPO" table, press the row to open the product. If the site has the "Customer support" module, refusals also come in the daily to-do list of the operators. What to do about each reason is told in [the guide to connecting](guide.md#if-the-products-dont-appear).

## Replace the key

The card of the key on OPOTOPO shows until when the key is valid. Before that date press "Reissue" there, then in the admin area open "Settings" → "OPOTOPO", press "Change" and paste the new key. If the key expires, listings stop updating and orders stop coming to the site.

After the key is replaced, the site sends all products again.

## Sell more than the products of the shop

- Modules and themes from the extension catalog of the site go to OPOTOPO by themselves
- To sell goods of your own module, give the [developer guide](../../../docs/module-development/opotopo.md) to its developer

Orders for them stay in your OPOTOPO account and don't appear on the site.

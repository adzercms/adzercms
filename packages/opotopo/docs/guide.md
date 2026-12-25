# Selling products on OPOTOPO

English | [Русский](guide.ru.md)

How to put the products of your [online shop](../../shop/docs/guide.md) on the [OPOTOPO](https://opotopo.com/en) marketplace: the site creates the listings by itself, updates prices and quantities and gets the orders. You don't have to be a programmer or have any other special skills, access to the admin area of the site and an OPOTOPO account are enough.

## Prepare the OPOTOPO account

1. Add the address where the products are on the ["Addresses" tab](https://opotopo.com/en/profile/settings?tab=addresses). OPOTOPO doesn't publish products without an address.
2. Open ["Marketplace seller status"](https://opotopo.com/en/profile/seller-settings?tab=status) and complete the items of the list. If an organization sells, get the status for the organization. Without the status the listings come out, but nobody can buy the products on OPOTOPO, and no orders come to the site.

## Connect the site

1. Open "Extensions" in the admin area, find "OPOTOPO" and press "Install". The installation starts within a minute, the "Operations" tab shows its progress.
2. On OPOTOPO open ["API and MCP"](https://opotopo.com/en/profile/developers) and press "+ API key". Under "Acts on behalf of" choose who sells: you or your organization. Check "Edit listings", "Orders and sales" and "Event webhooks", create the key and copy it at once, OPOTOPO doesn't show it again.
3. In the admin area open "Settings" → "OPOTOPO", press "Change", paste the key and save it.
4. Choose "On" under "Publish listings" and press "Save". While it is off, new listings stay drafts, the site publishes them when you turn it on.

   ![The settings of the OPOTOPO module, the Change button and Publish listings are outlined](images/en/settings.png)

Leave "Seller organization ID" empty: you've already chosen the seller together with the key.

Within an hour the site sends all active products that can be bought. You don't need to mark them.

## Choose the categories

OPOTOPO doesn't know the categories of your shop yet, so it refuses the products at first. "Settings" → "OPOTOPO" shows them in the "Refused by OPOTOPO" table with the reason "The shop category is not mapped to an OPOTOPO category" and the name of the category.

![The Refused by OPOTOPO table: the product and the category that OPOTOPO doesn't know](images/en/refused.png)

On OPOTOPO open the ["Sources" tab](https://opotopo.com/en/profile/ads?tab=feeds) and choose an OPOTOPO category for each category under "Your catalog categories". Within an hour the site sends the products again.

You do this once for each category. When you add a category to the shop later, choose a category of OPOTOPO for it too.

## Set up payment and delivery

OPOTOPO checks new listings and then shows them to buyers.

If an organization sells, buyers can pay on OPOTOPO after it has checked the code of the product. On the site open the "Categories" tab in "Products", choose a category and fill in "TN VED or OKPD 2 code". It fits all products of the category and its subcategories, and a product with another code gets its own on its page. Digital products don't need the code. Products with mandatory labeling are sold on OPOTOPO without payment on the marketplace.

What the site doesn't know, fill in in the listing in ["Listings"](https://opotopo.com/en/profile/ads):

- "Own delivery, ₽", if you deliver products yourself. 0 means free delivery
- The document of conformity, if its fields have appeared under the product code. When you change the code on the site, enter the document again

The site doesn't fill in these fields.

How to fulfil orders and what the site changes in the listings is told in ["Running sales on OPOTOPO"](manage.md).

## If the products don't appear

Look at the reason in "Settings" → "OPOTOPO", in the "Refused by OPOTOPO" table. After you fix it, the site sends the product again within an hour.

- The shop category is not mapped. [Choose an OPOTOPO category for it](#choose-the-categories)
- The place is not set. Add an address to the OPOTOPO account
- A characteristic is empty. The OPOTOPO category requires it. Add a characteristic with the same name to the shop and give the product a value from the list of OPOTOPO. If the shop has no characteristics, fill it in in the listing on OPOTOPO
- The product code is not in the classifier. Correct "TN VED or OKPD 2 code" on the page of the product, and if it is empty there, in its category
- Two variants are the same. The variants of a digital product have files of the same formats. Leave one variant or upload files of different formats to them

If there is neither a listing nor a row in the table:

- The product isn't active. Check "Active" on its page
- More than an hour has passed, and no product has appeared. The [scheduler](../../../docs/maintenance.md#scheduler) doesn't work on the server, pass this link to the person who set up the site

If the same page says that orders don't reach the site because the key lacks permissions, create a new key with all three permissions and replace the old one.

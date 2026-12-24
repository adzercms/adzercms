# Posting products in Telegram, MAX and VK

English | [Русский](guide.ru.md)

How to post the products of your [online shop](../../shop/docs/guide.md) in channels of Telegram and MAX and in a VK community. You don't have to be a programmer or have any other special skills, access to the admin area of the site and the rights of an administrator in the channel or the community are enough.

## Install the modules

Open "Extensions" in the admin area and install a module for every place where you want posts: "Telegram channel", "MAX channel", "VK community".

The installation starts within a minute, the "Operations" tab shows its progress. After it the menu of the admin area has "Publications".

## Connect Telegram or MAX

A bot writes the posts in the channel. The site has installed the module of the bot together with the module of the channel.

1. Open "Settings" → "Telegram bot" or "MAX bot" and get the token of the bot by the steps under "Getting access".
2. Turn on "Active", paste the token and press "Save".

   ![The settings of the Telegram bot with the steps, the Active switch and the token are outlined](images/en/bot.png)

3. Open "Settings" → "Telegram channel" or "MAX channel". By the steps on the page add the bot to the administrators of the channel and copy the address of the channel.
4. Turn on "Active", paste the address and press "Save".

   ![The settings of the Telegram channel with the steps, the Active switch and the address of the channel are outlined](images/en/channel.png)

A bot in MAX can be created by an organization, a sole trader or a self-employed person. Moderators of MAX check the bot before it starts working.

## Connect VK

1. Open "Settings" → "VK community" and create an access key by the steps under "Getting access".
2. Turn on "Active", paste the key and press "Save".

## Post a product

1. [Add a product](../../shop/docs/guide.md#add-a-product) or open one that you already have.
2. Check "Publish in channels" at the bottom of the page. A new product has it checked already.

   ![The Publications section on the page of the product, Publish in channels is outlined](images/en/mark.png)

3. Make sure that "Active" is checked and press "Save".

The post comes out within a minute: the name, the description, the photos and the link to the product. While the product isn't active, there is no post.

| Where | Photos | Text with the name and the link |
|---|---|---|
| Telegram | up to 10 | up to 1024 characters with photos, up to 4096 without them |
| MAX | up to 12 | up to 4000 characters |
| VK | one, in the link to the product | up to 15,000 characters |

The site shortens a longer description, the name and the link stay whole.

A product comes out in a channel once. If you edit or delete the product later, the post stays as it was.

Only the products of the shop are posted. For records of a module of your own, [the developer of the module](extending.md) adds the posts.

## If a post didn't come out

Open "Publications". The number next to it in the menu shows how many posts were refused.

![The Publications section with a refused post: its reason, the number in the menu and the Repeat button are outlined](images/en/refused.png)

- "Refused". The reason is written under the status. Fix it and press "Repeat"
- "Sending was interrupted". The site doesn't know whether the post came out. Look into the channel first: if the post is there, delete the row, "Repeat" would add a second post
- "Waiting" with a reason. The channel doesn't take posts for a while, the site tries again by itself, up to five times
- "Waiting" for more than a minute without a reason. Check that "Active" is still on in the settings of the channel. If it is, the [scheduler](../../../docs/installation.md#scheduler) doesn't work on the server, pass this link to the person who set up the site
- The page of the product has no "Publish in channels". No channel is connected, or the product has already come out in all of them

If you don't need a post any more, delete its row before the post comes out.

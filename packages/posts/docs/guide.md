# Posts in your channels: a guide for the owner

English | [Русский](guide.ru.md)

This guide is for the owner of a site. After it a new record of your site, such as a finished work, will come out as a post in your Telegram channel, in your MAX channel and on the wall of your VK community. You add the record once, on the site.

## Add the modules

1. Open "Extensions" in the admin area and install "Posts in channels".
2. Install a module for each place where you want your posts: "Telegram channel", "MAX channel", "VK community". Together with "Telegram channel" the site installs the "Telegram bot" module, together with "MAX channel" the "MAX bot" module: a bot writes the posts for you.
3. Make sure that the [scheduler](../../../docs/installation.md#scheduler) runs on the server. It sends the posts once a minute.

"Publications" appears in the menu of the admin area.

## Connect a channel

Open "Settings" and choose the module of the channel. The page tells you step by step what to do. In short:

- Telegram: add the bot to the administrators of the channel, then paste the link of the channel, for example `https://t.me/my_channel`. If the channel is private, paste the link of any of its posts
- MAX: add the bot to the administrators of the channel, open the channel at https://web.max.ru and paste the address of the page
- VK: create an access key in the settings of the community and paste the key

Then turn on "Active" and save. If the address isn't an address of a channel, the site says so and doesn't save it.

## Publish a record

The form of a new record has a mark "Publish in channels" with the names of the channels you have connected. Leave it on and save the record. The posts come out within a minute.

For a product of the online shop this mark is on the page of the product. While you are preparing a new product and "Active" is unchecked, no post comes out. It comes out when you check "Active" and save the product. If the product was on the site before you connected the channel, check "Publish in channels" yourself and save the product.

A post has the title, the text and the link to the page of the record on your site. What else gets into the post depends on the channel:

| Channel | Photos and video | Length of the text |
|---|---|---|
| Telegram | up to 10 photos, or 9 photos and an MP4 video up to 50 MB | 1024 characters with photos, 4096 without them |
| MAX | up to 12 photos, or 11 photos and a video up to 250 MB | 4000 characters |
| VK | the link with the picture of the page. VK doesn't let a community key upload photos | 15,000 characters |

If the text is longer, the site cuts its end. The title and the link stay whole. If a video doesn't suit the channel, the post comes out without it, and people can watch the video by the link.

A record comes out in a channel once. If you edit or delete the record later, the post in the channel stays as it was.

## If a post didn't come out

Open "Publications". Each row is one record in one channel:

- "Waiting": the post will come out within a minute. If the channel asked to wait, the site makes up to five attempts by itself
- "Published": click the mark to open the post in the channel
- "Refused": the reason is written under the mark. Fix it and press "Repeat": the site sends the record as it is now. The number of refused posts is shown next to "Publications" in the menu

The usual reasons:

- The bot isn't an administrator of the channel or may not publish posts. Give it this right in the channel
- The bot is switched off or has no token. Turn it on in the settings
- The sending was interrupted, and the site doesn't know whether the post came out. Look into the channel first: if you press "Repeat" while the post is there, the channel gets a second one

If a post is no longer needed, remove its row. You can remove a post that is waiting or refused.

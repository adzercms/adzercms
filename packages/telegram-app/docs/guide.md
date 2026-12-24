# The account area in Telegram

English | [Русский](guide.ru.md)

How to open the account area of an AdzerCMS site inside Telegram: a user presses a button of your bot and gets into the account without a password. You don't have to be a programmer or have any other special skills, access to the admin area of the site and a Telegram account are enough.

The address of the site has to start with `https://`, Telegram doesn't accept other addresses.

## Install the module

Open "Extensions" in the admin area, find "Account in Telegram" and press "Install". The installation starts within a minute, the "Operations" tab shows its progress.

## Connect the bot

1. Open "Settings" → "Account in Telegram".
2. By the steps under "Getting access" choose or create a bot in Telegram, send it the address of the account area and copy the ID of the bot.
3. Turn on "Active", paste the ID and press "Save".

   ![The settings of the module with the steps, the Active switch and the ID of the bot are outlined](images/en/settings.png)

If the site already has sign-in with Telegram or sends notices through the "Telegram bot" module, choose the same bot. Then Telegram asks a new user whether the bot may write to them, and the site sends notices there.

Don't connect one bot to two sites: the owner of one site could get into the accounts of its users on the other.

If the first step on the settings page is a ready link of a shared bot, you don't need a bot of your own. Turn on "Active", press "Save" and give users this link.

## Give users the link

The link `https://t.me/<bot name>?startapp` opens the account area at once. Put it on the site, in social networks and in messages to customers. The profile of the bot gets a button that does the same.

To have the button in the chat with the bot too, next to the message field, open "Bot Settings" → "Menu Button" in [@BotFather](https://t.me/BotFather) and send the same address and the text of the button.

## What a user sees

Those who have already signed in to the site with Telegram or connected the bot to their account get into the account area at once. For the others Telegram opens a page with two buttons:

- "Create an account": the site creates an account with the name and the photo from Telegram. The button is there only if users may register themselves. In a shop turn on "Settings" → "Online shop" → "Buyers register themselves"
- "I have an account": the user signs in as usual and presses "Connect"

The next time the account area opens at once. Its colors follow the theme chosen in Telegram.

A user disconnects Telegram in the profile on the site.

## Check

Open the link in Telegram on your phone, press "I have an account", sign in and press "Connect". Close the account area and open the link again: it opens without a password.

## If the account area doesn't open

- The link opens a chat with the bot. The mini app isn't enabled in the bot, go through the steps on the settings page again
- "This address opens the account inside Telegram". The page is open in an ordinary browser. Open the link in Telegram
- "Telegram has not confirmed the sign-in". More than an hour has passed since the account area was opened, close it and open it again. If the message comes back, "Bot ID" on the settings page belongs to another bot
- The page isn't found. "Active" is off in the settings of the module

# Taking payments on the site

English | [Русский](guide.ru.md)

How to connect online payment to an AdzerCMS site. You don't have to be a programmer or have any other special skills, access to the admin area of the site and a contract with YooKassa or T-Bank are enough. Transfers to your card need no contract.

## Choose a way to pay

| | YooKassa or T-Bank | Transfer |
|---|---|---|
| How the customer pays | by QR code through SBP, by card or another way on the page of the service | sends money to your card or phone number in the app of their bank |
| Who confirms the payment | the site | you, with a button in the admin area |
| Receipt | sent by the service | none, the site gives no receipt |
| Refund | the site returns the money when you cancel the order | you return the money |
| Smallest amount | 1 ₽ in YooKassa, 10 ₽ in T-Bank | any |

Only one of these modules works at a time. When you install another one, the site asks whether to replace the first.

## Install the module

Open "Extensions" in the admin area, find "YooKassa", "T-Bank" or "Payment by transfer" and press "Install". If the site asks whether to go on with a version that isn't verified, press "Yes".

![The Extensions section with the YooKassa module, the Install button is outlined](images/en/install.png)

The installation starts within a minute, the "Operations" tab shows its progress.

## Set up YooKassa or T-Bank

1. Open "Settings" and choose "YooKassa" or "T-Bank" in the "Integrations" group.
2. Get the keys by the steps in "Getting access" on the same page. With YooKassa take the step with the notification URL too: without it the site learns about a payment up to five minutes late.
3. Press "Change" under "Credentials", paste the keys and save.
4. Fill in the fields of the receipt and press "Save". Don't leave "not set" in any of them, or the service refuses the payment.

![The settings of YooKassa, the Change button of the credentials and the Taxation system field are outlined](images/en/settings.png)

- "Taxation system": yours. If you issue receipts yourself, not through YooKassa or the cash register of T-Bank, choose "No receipt"
- "VAT rate": yours, or "No VAT" if you don't pay it
- "Payment mode", in T-Bank "Payment method": "Prepayment 100%" if the customer gets the goods or the service after the payment, "Full payment" if at once. After a prepayment the site sends the second receipt itself, when you complete the order or the lead
- "Payment subject", in T-Bank "Payment object": what you sell, for example a service. For the products of the shop the site puts goods, for delivery a service
- "Payment subject of the closing receipt": what to put in the second receipt, usually the same
- "Card payment fee, %" and "SBP payment fee, %" in the settings of T-Bank are for the billing module only, leave them empty without it

If you aren't sure about the taxation system and the VAT rate, ask your accountant.

## Set up transfers

Open "Settings", choose "Payment by transfer" in the "Integrations" group, enter the phone number and the bank or the card number and save.

![The settings of transfers: a phone number and a bank](images/en/transfer-settings.png)

The site waits for a transfer for two days. Another number of days goes in "Payment term, days".

## Turn payment on

- In the shop: turn on "Online payment" in "Settings" → "Online shop". The rest is in [Starting an online shop](../../shop/docs/guide.md#start-taking-orders)
- For a lead: enter the amount on the page of the lead, save and press "Request payment". Send the client the link that appears
- In the account area: turn on the balance

## Turn on the balance

The balance is money that a customer puts on the site in advance and then pays for orders with.

1. Install "User balance" in "Extensions". "Balance" appears in the account area of every user, "Finance" in the menu of the admin area.
2. Open "Settings" → "User balance". Enter the smallest top-up and, separated by commas, the amounts to offer as buttons.
3. For customers to sign up themselves, turn on "Users sign up themselves" in "Settings" → "General". Without it add them yourself: "Users" → "+ User".
4. For customers to pay for orders from the balance, turn on "Payment from the balance" in "Settings" → "Online shop".

## Take the first payment

Check the payment with a small amount of your own money.

1. In "Users" press "+ User", enter your email address and press "Create". The page of the user opens.
2. Press "Log in as the user" and open "Balance".
3. Choose an amount and press the button of payment.

   ![Topping up the balance: the amounts to choose from, the payment button is outlined](images/en/top-up.png)

4. With YooKassa or T-Bank pay by the code or on the page that opens. The site says "Payment confirmed", and the money is on the balance.

   For a transfer the site shows where to send the money. Send exactly this amount with this comment: the comment tells you who paid.

   ![The transfer page: phone number, comment and amount, the comment is outlined](images/en/transfer.png)

5. Press "Back to admin" at the top of the page.
6. When the transfer comes, open "Finance", go to the "Transfer payments" tab and press "Credit".

   ![The Transfer payments tab with one transfer, the number of transfers in the menu and the Credit button are outlined](images/en/transfers.png)

Payment works. How to credit transfers, return money and change a balance is in [Working with payments and balances](manage.md).

## If something doesn't work

- "Online payment isn't set up. Contact us to top up the balance". The settings of the payment module have no keys, or neither a phone number nor a card for transfers
- "The payment service refused", then the reason. Compare the keys with the ones in your account at the service and check that no field of the receipt says "not set". T-Bank with a cash register connected also refuses if you have chosen "No receipt"
- "Add a phone or email to your profile: the receipt goes there". The user has neither. Enter one on the page of the user in the admin area
- The money is gone from the card, but the site doesn't show it. The site asks the service again every five minutes. If nothing changes in ten minutes, the [scheduler](../../../docs/maintenance.md#scheduler) doesn't run on the server. Pass this link to the person who set the site up

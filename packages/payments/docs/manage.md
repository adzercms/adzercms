# Working with payments and balances

English | [Русский](manage.ru.md)

How to credit transfers, return money and change the balances of customers on an AdzerCMS site where [payment is connected](guide.md). You don't have to be a programmer or have any other special skills, access to the admin area of the site is enough.

## Credit a transfer

When the bank tells you that money has come, open "Transfer payments", find the row with the same amount and comment and press "Credit". The site marks the order or the lead as paid or tops up the balance. If customers have a balance on the site, "Transfer payments" is a tab of "Finance".

- The customer has changed their mind: press "Cancel" in the row
- The money comes when the row is gone: it is on the "Cancelled" tab, credit it there
- The amount is different: don't press "Credit", the site would count the amount in the row. If the customer was topping up the balance, [enter](#change-a-balance) the amount that came
- You have credited the wrong top-up: open "Finance", press its row and then "Revoke the credit"

## Return money

- For an order: [cancel it](../../shop/docs/manage.md#cancel-an-order-and-return-the-money)
- For a lead: press "Close" on its page and choose a refusal
- For a top-up of the balance: make a refund in your account at YooKassa or T-Bank, then [take the same amount](#change-a-balance) off the balance

The site returns money for an order or a lead itself if the customer paid through YooKassa or T-Bank: it sends the refund within five minutes, and the bank decides how long the money takes. A transfer you return yourself, the site reminds you of the amount.

## Change a balance

Open the customer in "Users", go to the "Balance" tab and press "Change balance".

![The Change balance window: an adjustment of −200 with a comment, the type and the amount are outlined](images/en/entry.png)

- "Top-up": the money came past the site, for example in cash
- "Adjustment": a discount, a gift or a correction. An amount with a minus is taken off the balance

The customer sees the operation and the comment in the history of the balance. The site sends no receipt for it.

![The Balance tab of a customer: 800 ₽ after a transfer of 1000 ₽ and an adjustment of −200 ₽](images/en/balance.png)

If you made a mistake, press the row of the operation, correct the amount or the comment or delete the operation. This works only for operations entered by hand.

## Find a payment

"Finance" shows the top-ups and charges of all customers. The search finds them by the number of the customer, the comment, the number of the payment and the number of the operation in YooKassa or T-Bank. The number of the customer, for example u000123, is also the comment of their transfers, and the customer can sign in with it instead of an email address.

- "Awaiting payment": the customer has started a payment and hasn't finished it
- "Rejected": the service or the bank refused it
- "Cancelled": the customer didn't pay in time, a day in YooKassa and T-Bank

## Delete a customer with a balance

- A customer can't delete their account while there is money or a debt on the balance. Return the money first
- You can't delete a customer whose balance had operations, only press "Archive" on their page: the history of payments stays

# Working with invoices

English | [Русский](manage.ru.md)

How to work with invoices and acts on an AdzerCMS site where they are [set up](guide.md): payments, reconciliation statements, corrections and new details. You don't have to be a programmer or have any other special skills, access to the admin area of the site is enough.

## Issue an invoice

Open the customer in "Users", go to the "Invoices" tab and press "+ Invoice". The amount of the last paid invoice is already in the window.

The customer can issue an invoice too. Give them a password with the "Issue" button on the page of the user, and they find "Business" in their account with the invoices, the acts and their company.

![The account of the customer with one invoice, "Invoices" in the menu and the "+ Invoice" button are outlined](images/en/cabinet.png)

The customer enters only the amount. The line of such an invoice and of its act is "Payment by invoice, payer INN …". If you need the name of the service there, issue the invoice yourself.

## Mark a payment

If the site doesn't read the bank statement, open "Invoices" and press "Paid" in the row of the invoice. The act gets the date of this day, so mark the payment on the day the money comes.

An invoice paid late is already cancelled, but it still has the "Paid" button. You don't have to issue a new one.

You can't undo the mark: before you press "Yes", compare the number and the amount.

## Sort out a payment

If you've connected a [bank](guide.md#mark-payments-by-the-bank-statement), the payments of your customers are in "Invoices", on the "Inflows" tab. Those with the status "Awaiting the operator" are the ones the site couldn't match with an invoice: the amount is different, the payment names no number, or there are several suitable invoices.

Press the row of the payment and choose what to do:

![A payment without an invoice number, the choice of an invoice of the same amount is outlined](images/en/inflow.png)

- "Pay the invoice": choose the invoice the customer paid. The list has only invoices for the same amount
- "Not for services": the money came for something else, and no invoice is needed

If the customer paid a different amount, issue an invoice for it and choose this invoice for the payment.

The site shows only the payments of the companies your customers added. If you've installed "Customer support", the payments that wait for you also come in the morning list of tasks.

## Make a reconciliation statement

Open the customer in "Users", on the "Organizations" tab press the row of the company, then "Statement". Choose the period above the document. The statement shows the invoices, the payments and who owes whom. The customer can download the same statement in their account: the "Statement" tab of "Invoices".

![A reconciliation statement with invoices, payments and the balance](images/en/statement.png)

## Correct an invoice

An issued invoice doesn't change. If there is a mistake in the service, the amount or the details, press "Cancel" in its row and issue a new one with the right data.

A paid invoice can't be cancelled.

## Change the details

- Your bank details have changed: open "Organizations", on the "Operator" tab press the row of your company and correct the fields. Only new invoices get the new details, the issued ones keep the old
- You issue invoices from two companies: add both. The invoice window then asks for the payee
- The customer has changed the company: add the new one on the "Organizations" tab and uncheck "Active" in the old one. A company with invoices can't be deleted
- The customer's company has no stamp: check "No seal" in its details, and the place for the stamp leaves the act

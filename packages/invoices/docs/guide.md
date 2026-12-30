# Invoices and acts for companies

English | [Русский](guide.ru.md)

How to issue invoices and acts to companies on an AdzerCMS site. You don't have to be a programmer or have any other special skills, access to the admin area of the site and the bank details of your company are enough. The documents follow the Russian rules: amounts are in rubles, companies are found by INN, the taxpayer number.

## Install the module

Open "Extensions" in the admin area, find "Invoices for companies" and press "Install". If the site asks whether to go on with a version that isn't verified, press "Yes".

The installation starts within a minute, the "Operations" tab shows its progress. "Organizations", which keeps the details of companies, and "Dompdf", which makes PDF files, are installed together with the module.

## Fill in your details

1. Open the "Operator" tab of the "Organizations" section and press "+ Organization".
2. Enter the details of your company and press "Create organization". The BIK, the bank and both accounts go to the invoice: without them the customer can't pay it.
3. Press the row of the organization and upload images of your signature and stamp, a PNG with a transparent background is best. The site puts them in the documents. Without them the place for the signature stays empty, and you sign the printed document.

![The page of the organization, the BIK, the settlement account and the images of the signature and the stamp are outlined](images/en/requisites.png)

## Set the VAT and the term of payment

Open "Settings", choose "Invoices for companies", fill in the fields and press "Save".

![The settings of the module: the VAT rate, the term of payment and the payment basis](images/en/settings.png)

- "VAT rate, %": your rate. The VAT is a part of the invoice amount, the site doesn't add it on top. If you don't pay VAT, enter 0
- "Invoice payment term, days": how long the site waits for the payment, 5 days if the field is empty. After that the invoice is cancelled
- "Payment basis": the contract, such as "Contract No. 7 of 01/15/2027", if it's the same for all customers. Without it the act refers to the invoice

## Issue the first invoice

Check everything on yourself first: enter your own email in the first step.

1. In "Users" press "+ User", enter the email of the customer and press "Add". The page of the user opens.
2. On the "Organizations" tab press "+ Organization", enter the details of the customer's company and press "Create organization".
3. On the "Invoices" tab press "+ Invoice".
4. In "Service" write what the customer pays for: the text becomes the line of the invoice and the act. Enter the amount and press "Issue".

   ![The invoice window with a service and an amount, the Service field is outlined](images/en/issue.png)

The page of the invoice opens. The customer gets a letter with the invoice as a PDF file. If the letter doesn't come, set up the [mail server](../../../docs/installation.md#first-settings) or send the file yourself: the "Download" button is on the same page.

![An issued invoice with bank details, the service, the signature, the stamp and a payment QR code](images/en/invoice.png)

The customer pays by the details or scans the QR code in the app of the bank.

## Mark the payment

When the money comes, open "Invoices" and press "Paid" in the row of the invoice. If customers have a balance on the site, "Invoices" is a tab of "Finance".

![The Invoices section with one invoice, the Paid button is outlined](images/en/invoices.png)

The site makes an act dated today and sends it to the customer. To see it, press the number of the act in the row of the invoice. All the acts are on the "Acts" tab.

![The act of the paid invoice](images/en/act.png)

The invoices work. How to handle payments, make a reconciliation statement and correct an invoice is in ["Working with invoices"](manage.md).

## Fill in details by INN

With the DaData service you enter the INN, and the site finds the name, the address and the head of the company. It finds a bank by its BIK.

1. Install "DaData" in "Extensions".
2. Open "Settings", choose "DaData" and get the key by the steps in "Getting access".
3. Turn on "Active", enter the key and press "Save".

## Mark payments by the bank statement

If your settlement account is in Sber or T-Bank, the site can read the statement and mark invoices as paid itself.

1. Install "SberBusiness" or "T-Business" in "Extensions".
2. Open "Settings", choose the module and get access by the steps in "Getting access".
3. With Sber open "Invoices", go to the "Bank" tab and press "Give consent". SberBusiness asks the owner of the account to confirm access to the statement.
4. Look at the "Bank" tab again in ten minutes. If the status is "Active", the site reads the statement. Otherwise the tab shows the reason.

The site reads the statement every ten minutes and marks an invoice as paid when the money comes for the same amount and the payment names the number of the invoice. Without the number the site looks for the only unpaid invoice of this company for this amount. The payments it couldn't match [wait for you](manage.md#sort-out-a-payment).

## If something doesn't work

- The page of the user has no "Organizations" and "Invoices" tabs. You haven't filled in [your details](#fill-in-your-details), or "Active" is unchecked in them
- The "Invoices" tab has "+ Organization" instead of "+ Invoice". The customer has no active company: add it or check "Active" in it
- The customer doesn't get letters. Check the email in "Users" and the [mail server](../../../docs/installation.md#first-settings)
- The money has come to the bank, and the invoice isn't paid. Look at the "Bank" tab. If it shows no error, check that the [scheduler](../../../docs/maintenance.md#scheduler) works on the server: send this link to the person who set up the site

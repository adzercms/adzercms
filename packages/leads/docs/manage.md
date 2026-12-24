# Working with leads

English | [Русский](manage.ru.md)

How to work with the requests of an AdzerCMS site after the [form is on it](guide.md): stages, deadlines, commercial offers and payment. You don't have to be a programmer or have any other special skills, access to the admin area of the site is enough.

## Take a lead to work

1. Open the lead in "Leads". Press the phone number to call the client or the email to write.
2. In "Handling" choose the stage and the manager, set the due date and the amount, press "Save". A lead in progress moves to the "In progress" tab.
3. Write down what you agreed on in "Note" and press "Add note". The client doesn't see the notes.

![The page of the lead with its handling and feed, the stage and the due date are outlined](images/en/handling.png)

"Feed" keeps the message of the client, the notes and every change: who changed what and when. If the same client has left other requests, the page shows them under "Leads of this client".

To add a request taken by phone, press "+ Lead" in "Leads".

## Keep the deadlines

A due date that has passed turns red in the list, and the "Overdue leads" tile on the first page of the admin area shows how many such leads there are.

To get a list of overdue leads every morning at 9:00, install the "Customer support" module. The site sends the list to all administrators.

## Close a lead

Press "Close" and choose the outcome:

- "Done": the client got what they wanted
- "Refused": type the reason
- "Spam": the lead leaves the statistics

![The window of closing a lead: Refused with a reason](images/en/close.png)

If the reasons repeat, list them in "Settings" → "Website leads" → "Refusal reasons, separated by ;", and the site offers them while you type.

To take a closed lead back to work, open it on the "Closed" tab, choose another stage and save.

## Add stages of your own

Open "References" → "Lead stages", press "+ Stage", type a name and choose a group. The group decides on which tab the leads of the stage are: "Awaiting prepayment" from the "In progress" group is on the tab of the same name.

![The Lead stages tab: the Awaiting prepayment stage in the In progress group](images/en/stages.png)

Drag the rows to change the order of the stages in a group. A stage that has leads and the last stage of a group can't be deleted.

## Send a commercial offer

Install the "Dompdf" module, and the page of the lead has the "Commercial offer" button. It opens a PDF with your logo, the client, the topic, the amount and the contacts of the manager.

The offer is valid for 14 days. To change the term, fill in "Settings" → "Website leads" → "Commercial offer validity, days".

## Take payment

You need one of the modules "YooKassa", "T-Bank" or "Payment by transfer" with its keys or details filled in.

1. Set the amount of the lead and save it. The page shows "Payment".
2. Press "Request payment of …", copy "Payment link" and send it to the client.

The client pays by the link without signing up. All administrators get a notice of the payment, and the lead is marked "Paid".

- You can change the amount until the client pays, the link stays the same
- If you close a paid lead as "Refused" or "Spam", YooKassa and T-Bank return the money to the client. A transfer you return yourself, the site reminds you of it
- A lead can't be paid in parts

## Export the leads and see how many there are

"Export CSV" downloads the leads of the open tab as a file for Excel. If you have searched or filtered the list, the file has only the leads found.

The first page of the admin area shows how many leads came today and this week. Press a tile to open them as a list.

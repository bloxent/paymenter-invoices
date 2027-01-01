# Invoices for Paymenter

Bills that look like yours, put together on the sheet itself or in one of four designs, and readable in Arabic too. Part of Bloxent, by Zrzur.

<!-- cover -->
![Invoices for Paymenter: bills people like to read](art/cover.png)
<!-- /cover -->

## What it does

- **Your own design, without code.** Eighteen parts, from the logo to the sums, which you pull to their place on the sheet. Press one and change its width, side, size, colour and ground. A part can show only while a bill is open, or only when it is paid. Four ways to begin, as many designs as you like, one step back, and the real PDF in seven languages before you use it.
- **A code to scan** that leads to the bill. It is drawn in your shop, nobody else is asked for it.
- **Your own words with the facts filled in**: `{customer}`, `{number}`, `{total}`, `{left}`, `{due}` and more.
- **Four designs for the PDF**: Plain, Band, Side and Slip (small, like a receipt). Your colour, your logo, your words above the list, under open bills, under paid bills, and at the foot of each page. Text on a light colour turns dark by itself.
- **Arabic from right to left**, with joined letters, numbers and addresses in the right order, and the columns turned round. The PDF writer of Paymenter cannot do this alone.
- **Several bills paid as one.** A customer with more than one open bill sees one button under their bills. The single ones are cancelled and say where they went; nothing is deleted, and each service is renewed as usual.
- **Notes**: words for the customer, on the page and on the PDF, and words only your team sees.
- **For the bookkeeping**: a list of any time as CSV, with net, tax, adjustments, total and payment references, or all PDFs in one file.

## What can be joined

Only open bills of one customer in one currency, for services that already run, with nothing paid on them and no payment on its way. First orders stay alone: Paymenter cancels an order that is never paid together with its bill, and that must not take others along.

<!-- pictures -->
## In pictures

### Put your bill together

Pull the parts on the sheet to where you want them, and change each one at the side.

![The editor with a bill on a white sheet](art/design.webp)

### Bills people like to read

In the design of your shop, with the state in one word.

![A bill in the shop](art/page.webp)

### Bills and lists

Every bill as a PDF, and one file for the bookkeeping.

![The list of bills](art/list.webp)

### A file for the bookkeeping

Choose the time, get one file.

![The dialog for the bookkeeping file](art/book.webp)

### In Arabic and on a phone

<img src="art/arabic.webp" width="66%" alt="The same page in Arabic, from right to left"> <img src="art/phone.webp" width="26%" alt="The same page on a phone">

<!-- /pictures -->

## Install

<!-- way -->
The short way is one press on our page [Bloxent](https://github.com/bloxent/paymenter-bloxent), or `blx shop install invoices` on the command line. By hand:
<!-- /way -->

Put the folder `BloxentInvoices` into `extensions/Others/` of Paymenter 1.6 or later, then turn it on under *Administration, Extensions*. Staff need the right *Join invoices, write notes on them, and download lists*. For the editor they need *Change how invoices look*.

## Good to know

- **Chinese needs a font of your own** (`.ttf`, in the settings): the font that comes with Paymenter has none of its signs. Without one, a Chinese customer gets the bill in English.
- If a design cannot be drawn for any reason, the bill of Paymenter is sent instead and the reason stands in the log.
- The extension draws what Paymenter counts. Whether a bill has all that the law asks for where you are is for you to check: use the foot of the page for company and tax numbers. It does not write electronic invoices (XRechnung, ZUGFeRD, Factur-X).

Tried with Paymenter 1.6.3 and made-up bills in all seven languages, and your own designs also in Arabic, open, paid and cancelled. Not tried: a tax adviser has not looked at the PDF, so let yours do it before you rely on it.

## Tests

`tests/run.sh <container>` runs in a local Paymenter; everything is rolled back at the end.

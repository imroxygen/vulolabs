# Customers

## What it does

**Customers** keeps a record of everyone who has placed an order: their contact details, saved addresses, order history and your private notes. A record is created automatically the first time someone orders, matched by email.

## Why it matters

You see who your best customers are, who buys again, and who has gone quiet. Notes let your team share what they know.

## The customer list

**Customers → All Customers** shows Customer (name and "Guest" or "Registered"), Email, Phone, Orders, Total spent, Last order and Since.

Ready-made views along the top:

| View | Shows |
|---|---|
| All | Every customer |
| New | Joined in the last 30 days |
| Repeat buyers | Two or more orders |
| High value | Spent 500 or more |
| Inactive | Ordered before, but not in 90 days |
| No orders | Have never placed an order |
| Registered | Have a site account |
| Guests | Checked out without an account |

You can **search name or email**, **Save view** to keep the current view and search as your own tab, **Quick edit** a customer's details, **Export** the list, and select several customers to delete them.

## A customer's page

Click a customer to open their page.

- **Orders**, **Total spent**, **Lifetime value**, **Average order** and **Last order** at the top.
- **Order history** - every order with its payment and fulfillment status.
- **Profile** - email, name and phone.
- **Addresses** - saved billing and shipping addresses. Add, edit or delete them; mark one as **Default billing** or **Default shipping**. A signed-in customer can also add, edit and delete their own addresses, and choose their defaults, on the **Addresses** tab of their account page. When a signed-in customer places an order, its billing and shipping addresses are saved there too (once each); the first ones become the defaults, and a default the customer already chose is kept. The checkout then fills in their default addresses. A customer whose orders were placed before addresses were saved gets the address of their latest order the first time their address book is opened, at the checkout or on their account page; once they empty it, it stays empty. Guests have no address book, so nothing is saved for them.
- **Notes** - internal only. Customers never see them.

Press **Update** to save changes; the page warns you when you have unsaved changes.

## Deleting a customer

Deleting a customer removes their profile, saved addresses and notes. **Their orders are kept**, because they are your sales records and carry the customer's name and email.

## Personal data requests

When a customer asks for their data, or asks you to erase it, use WordPress's own tools with their email address:

- **Tools → Export Personal Data** includes their customer record, saved addresses, orders (items, totals, addresses), product reviews and downloads.
- **Tools → Erase Personal Data** deletes their customer record, saved addresses, your notes about them and any unfinished checkout, and changes their reviews to *Anonymous*. **Orders are kept**, because a store usually has to keep its sales records; the result says how many. A developer can have finished orders anonymised as well (the `vulocart_privacy_erase_order_data` filter).

**Settings → Privacy** offers suggested text about what VuloCart collects, to copy into your privacy policy.

## Pro

With VuloCart Pro and the *Customer Growth* module, the customer page also has wishlist, saved carts, groups, segments, loyalty points, credit and wallet balance, communication history and a merged timeline.

## Related

- [ORDERS](ORDERS.md)

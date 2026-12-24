# Coupons

## What it does

A coupon is a code shoppers type at checkout to get money off: a percentage (10% off) or a fixed amount ($5 off). You create codes under **Marketing → Coupons** and decide who can use them: a minimum order, how many times the code works in total, when it expires, and which products or categories it is for. A shopper can use up to five codes on one order.

Coupons are part of the **Marketing** module, which is on in a new store. VuloCart Pro adds gift cards, automatic pricing rules, abandoned-checkout recovery, checkout links and upsells to the same Marketing menu.

## Why it matters

Codes are how most stores run a sale, thank a returning customer or track a campaign ("INSTAGRAM10"). They take the discount off on the server, so a shopper cannot change it, and the order keeps the code and the amount it took off.

## How to use it

### Create a coupon

1. Go to **Marketing → Coupons** and click **Add coupon**.
2. Enter the **Code**. Shoppers can type it in any case: `summer10` and `SUMMER10` are the same code.
3. Choose the **Discount type** (*Percentage off* or *Fixed amount off*) and the **Amount**.
4. Optional: set a **Minimum order**, a **Usage limit** or an **Expires** date.
5. Optional: limit the code to some products with **Only these products**, or to some categories with **Only these categories**. Pick them from the lists; leave both empty for a code that works on everything.
6. Optional: turn on **Cannot be combined with other codes** for a code that must be used on its own.
7. Leave **Active** on and save.

### What the shopper sees

In the checkout's order summary there is a **Have a coupon code?** link. The shopper enters the code and clicks **Apply**. The discount shows at once and the total updates. Each applied code is listed with its own **Remove** button, and **Add another code** opens the field again, up to five codes. A code that cannot be used says why: it does not exist, has expired, has been used up, the order is below its minimum, it is not for the products in the cart, it is already applied, or it cannot be combined with the codes already applied.

### After the sale

- The order screen shows the codes next to the discount ("Discount · SUMMER10, VIP5").
- **Used** on the coupon list counts each order placed with the code.
- **VuloCart → Reports** lists every code used in the dates you pick, with its orders, what sold with it and the discount given.

## Settings explained

| Field | What it does |
|---|---|
| **Code** | What shoppers type. Up to 50 characters; stored in capitals. Must be unique |
| **Discount type** | *Percentage off* takes that share off the subtotal (at most 100%). *Fixed amount off* takes that much off, never more than the subtotal |
| **Amount** | The percentage or the amount |
| **Minimum order** | The code only works when the cart subtotal is at least this. Empty: any order |
| **Usage limit** | How many orders in total can use the code. Empty: no limit |
| **Expires** | After this date and time the code stops working. Empty: never |
| **Only these products** | The code takes money off only these products. Empty: any product |
| **Only these categories** | The code takes money off only products in these categories, including their subcategories. Empty: any category. With both lists filled, a product in either one counts |
| **Cannot be combined with other codes** | The code works only on its own: it cannot be added to an order that has another code, and no other code can be added after it |
| **Subscription payments it lowers** | Shown with VuloCart Pro's subscriptions. 1 lowers the first payment only, 3 the first three, 0 every payment |
| **Active** | Off pauses the code without deleting it |

The list's status filter shows *Active*, *Ended* (expired or used up) and *Inactive* codes.

## Good to know

- The discount is taken off the products, not shipping or tax. A code limited to some products takes its percentage, or its fixed amount, off those products only; its minimum order counts only those products too.
- Codes add up in the order they were applied. Each is worked out on the full price of the products it is for, and together they never take more than those products cost.
- Tax is calculated on the price after the discount.
- When a code brings the total to 0 (a 100% code on an order with no shipping), the checkout asks for no payment method. The order is placed as paid, and its payment method shows as *No payment needed*.
- Up to five codes per order.
- To stop codes being guessed, one visitor can try 10 codes that don't work in 15 minutes. After that the checkout says to wait a few minutes.

## Related

- [CHECKOUT](CHECKOUT.md): the order summary where shoppers enter codes.
- [REPORTS](REPORTS.md): what each code brought in.
- [MODULES](MODULES.md): the Marketing card.

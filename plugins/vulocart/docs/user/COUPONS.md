# Coupons

## What it does

A coupon is a code shoppers type at checkout to get money off: a percentage (10% off) or a fixed amount ($5 off). You create codes under **Marketing → Coupons** and decide who can use them: a minimum order, how many times the code works in total, and when it expires.

Coupons are part of the **Marketing** module, which is on in a new store. VuloCart Pro adds gift cards, automatic pricing rules, abandoned-checkout recovery, checkout links and upsells to the same Marketing menu.

## Why it matters

Codes are how most stores run a sale, thank a returning customer or track a campaign ("INSTAGRAM10"). They take the discount off on the server, so a shopper cannot change it, and the order keeps the code and the amount it took off.

## How to use it

### Create a coupon

1. Go to **Marketing → Coupons** and click **Add Coupon**.
2. Enter the **Code**. Shoppers can type it in any case: `summer10` and `SUMMER10` are the same code.
3. Choose the **Discount type** (*Percentage off* or *Fixed amount off*) and the **Amount**.
4. Optional: set a **Minimum order**, a **Usage limit** or an **Expires** date.
5. Leave **Active** on and save.

### What the shopper sees

In the checkout's order summary there is a **Have a coupon code?** link. The shopper enters the code and clicks **Apply**. The discount shows at once and the total updates. **Remove** takes it off again. A code that cannot be used says why: it does not exist, has expired, has been used up, or the order is below its minimum.

One code per order.

### After the sale

- The order screen shows the code next to the discount ("Discount · SUMMER10").
- **Used** on the coupon list counts each order placed with the code.
- **VuloCart → Reports** lists every code used in the dates you pick, with its orders and the discount given.

## Settings explained

| Field | What it does |
|---|---|
| **Code** | What shoppers type. Up to 50 characters; stored in capitals. Must be unique |
| **Discount type** | *Percentage off* takes that share off the subtotal (at most 100%). *Fixed amount off* takes that much off, never more than the subtotal |
| **Amount** | The percentage or the amount |
| **Minimum order** | The code only works when the cart subtotal is at least this. Empty: any order |
| **Usage limit** | How many orders in total can use the code. Empty: no limit |
| **Expires** | After this date and time the code stops working. Empty: never |
| **Active** | Off pauses the code without deleting it |

The list's status filter shows *Active*, *Ended* (expired or used up) and *Inactive* codes.

## Good to know

- The discount is taken off the products, not shipping or tax.
- Tax is calculated on the price after the discount.
- When a code brings the total to 0 (a 100% code on an order with no shipping), the checkout asks for no payment method. The order is placed as paid, and its payment method shows as *No payment needed*.
- One code per order. Entering a new code replaces the one applied.
- To stop codes being guessed, one visitor can try 10 codes that don't work in 15 minutes. After that the checkout says to wait a few minutes.

## Related

- [CHECKOUT](CHECKOUT.md): the order summary where shoppers enter codes.
- [REPORTS](REPORTS.md): what each code brought in.
- [MODULES](MODULES.md): the Marketing card.

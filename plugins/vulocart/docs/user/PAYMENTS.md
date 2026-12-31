# Payments

## What it does

**VuloCart → Settings → Payments** controls how your customers can pay. The free plugin includes card payments through **Stripe**, **PayPal**, and three offline methods. VuloCart Pro adds Razorpay, and saved cards for subscriptions.

## Why it matters

Shoppers can only place an order if at least one payment method is switched on and ready. If none is, the Payment step has nothing to offer.

## The payment methods

The Payments tab is a list of methods. Each has an **Enable** switch and a **Configure** button that opens its settings.

| Method | How it works | Order starts as |
|---|---|---|
| **Manual payment** | You and the buyer arrange payment outside the store (cash, an invoice, a phone call). Switched on by default | The status you choose under *Payment status of new orders* (Pending by default) |
| **Bank transfer** | The buyer sends money directly. Under **Configure** you enter your bank details (account name, bank name, account number, sort code or routing number, IBAN, BIC / SWIFT) and **Other instructions**. Until the order is paid, the buyer sees them on the thank-you page, in the order email and on the order in their account, with their order number as the payment reference. Empty fields are left out | Pending until you mark it paid |
| **Cash on delivery** | The buyer pays in cash when the order arrives | Pending |
| **Stripe** | The buyer enters a credit or debit card on the checkout | Paid once Stripe confirms the payment |
| **PayPal** | The buyer pays with their PayPal account, or a card through PayPal | Paid once PayPal confirms the payment |

### Manual payment settings

| Setting | What it does |
|---|---|
| **Enable manual payment** | Offer the method at checkout |
| **Payment status of new orders** | Payment status a new manual-payment order starts at: Pending, Paid, Failed or Refunded |

### Stripe and PayPal

For each: create an account with the provider, copy its keys into VuloCart, then add the **webhook** so the provider can tell your site when a payment completes after checkout.

1. Find **Stripe** or **PayPal** in the list and press **Configure**.
2. Turn on **Enable Stripe** (or **Enable PayPal**).
3. Choose the **Mode**: **Sandbox** while you test, **Live** to take real payments.
4. Paste the keys for that mode (below).
5. Add the webhook address in the provider's dashboard (below).
6. Place a small test order.

Each mode keeps its own keys, so you can enter both sets and switch between them without retyping. Only the keys of the chosen mode are shown and used. While a method is in sandbox mode, its row in the list shows a **Sandbox** badge.

**Stripe**

| Field | Where to find it |
|---|---|
| **Publishable key** | Stripe dashboard → Developers → API keys: `pk_live_…` for Live, `pk_test_…` (with Test mode on) for Sandbox |
| **Secret key** | The same page: `sk_live_…` or `sk_test_…`. Keep it private |
| **Webhook signing secret** | Add a webhook endpoint in the Stripe dashboard pointing to `https://your-site.com/wp-json/vulocart/v1/payments/webhook/stripe`, with the `payment_intent.succeeded`, `payment_intent.payment_failed` and `payment_intent.canceled` events, then copy its signing secret (`whsec_…`). Test mode and live mode have separate endpoints, each with its own secret |

**PayPal**

| Field | Where to find it |
|---|---|
| **Client ID** and **Client secret** | From your app in the PayPal developer dashboard (Apps & Credentials). Sandbox and live apps are listed separately |
| **Webhook ID** | From a webhook on that app pointing to `https://your-site.com/wp-json/vulocart/v1/payments/webhook/paypal`. Add one to the sandbox app and one to the live app |

A method is offered at checkout only when it is switched on and its keys are saved. On the **Payment** step the buyer sees a card form (Stripe) or the PayPal buttons. Paying places the order; there is no second button to press. If the order cannot be placed (a product just sold out), the money goes back automatically, and if a buyer loses the page right after paying, it goes back within about two hours. If the provider refuses to return it, you get an email. This relies on WordPress's scheduled tasks (WP-Cron) running on your site. Some cards ask for an extra check (3-D Secure); the buyer completes it in the same window. Card details go from the buyer to Stripe or PayPal directly and never reach your site.

### Card charging (online gateways)

| Setting | What it does |
|---|---|
| **Charge the card** | **At checkout** charges the card right away. **Later, when I capture it** only holds the amount: you capture the payment from the order screen. Offline methods are not affected |

## Confirming a payment you received

For bank transfer and cash on delivery the order stays **Pending** until you confirm. Open the order and press **Mark as paid**, or change the **Payment** status to **Paid** and press **Update**.

## Refunds

Open the order, enter the **Refund amount** and press **Issue refund**. If the order was paid through an online gateway the money goes back through that gateway first, and the refund is then recorded. You can refund part of the total. Stripe can also capture part of an authorized payment; PayPal always captures the full amount.

## More with VuloCart Pro

VuloCart Pro adds **Razorpay** (cards, UPI and wallets in India) to the same list, and keeps the buyer's card with Stripe so subscription renewals are charged automatically. See the Pro guide on [payment gateways](../../../../../plugins/vulocart-pro/docs/user/PAYMENT-GATEWAYS.md).

## Related

- [ORDERS](ORDERS.md), [CHECKOUT](CHECKOUT.md)

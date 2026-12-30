# Payment Framework

Every payment method, offline or online, is a class that implements one interface. The Payment module collects them, charges through them and records what happened in a ledger. Nothing else in the plugin knows which gateway it is talking to.

Code: `classes/Payment/`.

## Parts

| Class | Job |
|---|---|
| `Payment\PaymentGatewayInterface` | The contract every gateway implements |
| `Payment\PaymentContext` | The input of a gateway call: `order_id` or `cart_token`, `amount`, `currency`, customer email and name, `description`, `capture_immediately`, `save_payment_method`, `saved_payment_method_ref`, gateway-specific `payment_data` and `metadata` |
| `Payment\PaymentResult` | The output of every gateway call; never a raw SDK response |
| `Payment\GatewayRegistry` | Collects gateways from the `vulocart_payment_gateways` filter (once per request) |
| `Payment\PaymentService` | Orchestrates: picks the gateway, calls it, writes the ledger |
| `Payment\WPDBTransactionLedger` | Writes `vulocart_payment_transactions` |
| `Gateways\ManualGateway`, `BankTransferGateway`, `CashOnDeliveryGateway` | The three offline gateways |
| `Gateways\StripeGateway`, `PaypalGateway` | The two online gateways (see [Stripe and PayPal](#stripe-and-paypal)) |
| `Rest` | `/payment/methods`, `/payment/intent`, `/payments/webhook/{gateway}`, order capture / cancel / history |
| `GatewayConfigRest` | The public config the storefront widgets need: `GET /payments/stripe/config`, `GET /payments/paypal/config`. Never a secret |

A gateway never sees a cart or an order object. This keeps the payment layer reusable: a subscription renewal calls the same `authorize()` an order does.

## The interface

| Method | Purpose |
|---|---|
| `get_id()` | Stable id. It becomes the order's `payment_method`, the `{gateway}` segment of the webhook route and the prefix of its settings keys |
| `get_label()` | Name shown in the Payment step and in Settings → Payments |
| `is_configured()` | Whether the gateway can run now (required settings saved, toggle on). Only configured gateways are offered |
| `supports_recurring()` | Whether a saved payment method can be charged off-session (needed by Subscriptions) |
| `supports_partial_capture()`, `supports_partial_refund()` | Whether `capture()` / `refund()` may settle less than the full amount |
| `authorize( $context )` | Authorizes a payment and, when `capture_immediately` is true (the usual case), captures it in the same call. Also serves as "create or confirm a payment intent" |
| `capture( $transaction_id, $amount, $context )` | Captures an authorized payment, in full or in part |
| `refund( $transaction_id, $amount, $context )` | Refunds a captured payment, in full or in part |
| `cancel( $transaction_id, $context )` | Voids an authorized, uncaptured payment |
| `handle_webhook( $request )` | Verifies the gateway's own signature and returns the resulting `PaymentResult`. An unsigned payload must never be trusted |

## Results and statuses

`PaymentResult::$status` is one of:

| Gateway status | Meaning | Becomes the order's payment status |
|---|---|---|
| `requires_action` | The shopper must finish something in the browser (3-D Secure, redirect) | `pending` |
| `authorized` | Funds are held, not captured | `pending` |
| `captured` | Funds are settled (see `captured_amount`) | `paid` |
| `failed` | The attempt did not succeed | `failed` |
| `canceled` | An authorization was voided | `failed` |
| `refunded` | Captured funds were returned (in full or in part) | `refunded` |

`PaymentResult::to_order_payment_status()` does that mapping. The result also carries `authorized_amount`, `captured_amount`, `refunded_amount`, a `gateway_transaction_id`, a `client_secret` for browser-side confirmation, an error message and the gateway's raw response.

## The two charge paths

**Inline** (`PaymentService::authorize_for_order()`). For gateways with nothing to confirm in the browser (the offline ones). The order exists; the charge happens in the same request that created it. If it fails, the order is removed again, `POST /orders` answers 409 with the gateway's `error_message`, and the cart is kept; `vulocart_order_created` does not run.

**Intent first** (`create_intent()` then `finalize_intent_for_order()`). For online gateways:

1. The storefront calls `POST /payment/intent` against the cart before the order exists. The gateway creates an intent and returns a `client_secret` (or equivalent).
2. The gateway's JavaScript widget finishes the payment in the browser. The widget is the one registered with `registerPaymentMethodRenderer()` ([CHECKOUT-ENGINE](CHECKOUT-ENGINE.md)); until it has confirmed, there is no "Place order" button. Once it has, the engine places the order by itself when Payment is the last step; the button is then only for another try.
3. The storefront places the order with the intent's `gateway_transaction_id`. `check_intent_for_order()` refuses the order (409) unless the payment was made for this cart, is unused, was not failed or returned, is in the order's currency and covers its total. The order takes the gateway from the ledger, not from the request. `finalize_intent_for_order()` then claims the payment for the new order id and reports its current state. A webhook may already have moved it past what the synchronous call returned.
4. Later changes arrive through `POST /payments/webhook/{gateway}`; `PaymentService::handle_webhook()` records each as a new ledger row. An order still waiting for its payment then becomes paid or failed (`Rest::settle_order()`); orders already settled do not change.

**A refused order gives the money back.** When `POST /orders` is refused after the payment was made (sold out, the cart grew, a slot was taken), `return_unused_payment()` refunds what was captured or voids what was only authorized, in the same request. The 409 says so, and its `data.pay_again` is `true` when the payment can no longer be used, so the storefront shows the payment form again. If the gateway will not return the money, `pay_again` is `false`, the payment can still pay for that cart, and the store's admin email gets the payment reference. A payment that was still clearing is returned when its webhook reports it went through (`return_late_payment()`). A payment whose order never came (the shopper paid and lost the page) is returned by the hourly event `vulocart_return_abandoned_payments` (`Payment\AbandonedPayments`): payments that went through after an hour, unfinished ones after a day. Each is tried once, and the store is emailed when the gateway refuses. Payments made before a store got this job are left alone. Orders for one cart are placed one at a time (`Database\Lock`), so a double click cannot return the payment of an order that went through.

`charge_off_session()` charges a saved payment method with no cart or order (used by subscription renewals).

## Paying an existing order

`Payment\OrderPayments` (`VuloCart()->order_payments`) lets a customer pay an order that was placed without a payment: a payment request, or a renewal in Pro.

- `offer( $order )` says how it can be paid: a pay token, the amount, the online methods, the bank details. It is null when there is nothing to pay. It is the `payment` field of `GET /customer/me/orders/{order_number}` and `GET /orders/track`. A draft can be paid once the store has asked for the payment.
- The account page shows it as a form (`src/blocks/account/PayOrder.tsx`) made of the checkout's own payment widgets. The pay token takes the cart token's place in `X-Cart-Token`, so a gateway's widget needs no change.
- `POST /payment/intent` hands a pay token to `pay()`, which charges the order's total and attaches the payment to the order in the same request, one at a time per order. A payment that cannot be used is returned. One that clears later is settled by its webhook (`settle()`).
- `link( $order )` is the address in the payment request email.

## Capture mode

Settings → Payments → Charge the card (`payment_capture_mode`): **At checkout** (`immediate`) charges at checkout; **Later, when I capture it** (`manual`) only authorizes, so the merchant captures later from the order screen (`POST /orders/{id}/capture-payment`). Offline gateways are not affected.

## Admin actions

All admin only (`manage_options`):

- `POST /orders/{id}/capture-payment` - capture an authorization, in full or in part
- `POST /orders/{id}/cancel-payment` - void an authorization
- `POST /orders/{id}/refund` - refund (goes through `OrderService::refund_order_via_gateway()`, at most `refundable_amount()`)
- `GET /orders/{id}/payment-transactions` - the ledger of the order

When the gateway refuses a capture, void or refund, the order does not change and the route answers 409 with the gateway's reason. `refund_order_via_gateway()` returns that as a `WP_Error`; an order paid online whose gateway is switched off is refused the same way. Orders with no gateway are only recorded as refunded.

## Writing a gateway

```php
class MyGateway implements \VuloCart\Payment\PaymentGatewayInterface { /* ... */ }

add_filter( 'vulocart_payment_gateways', function ( $gateways ) {
	$gateways['my-gateway'] = new MyGateway();
	return $gateways;
} );
```

1. Implement every method. A feature you do not support returns `false` from its `supports_*()` method and a `PaymentResult::failed()` from the call.
2. Read your settings from the plugin's settings option under keys prefixed with your gateway id. Add the fields to Settings → Payments with the `vulocart_settings_fields` JavaScript filter.
3. For a gateway that needs the browser, expose the public key through your own route and register a payment method renderer for your id.
4. Verify the signature of every webhook inside `handle_webhook()`.

`StripeGateway` and `PaypalGateway` (with their widgets in `src/blocks/checkout-engine/payments/`) are complete examples; so is vulocart-pro's Razorpay module.

To change a built-in gateway rather than add one, register a gateway with the same id after it (priority above 10): the last one registered under an id wins. That is how vulocart-pro's Stripe module adds saved cards.

## Stripe and PayPal

Both talk to the provider's REST API with `wp_remote_request()`; no SDK is bundled. Amounts are converted to the provider's unit inside the class (see [Currencies](#currencies)).

| | Stripe | PayPal |
|---|---|---|
| API | PaymentIntents | Orders v2 (OAuth token cached in the `vulocart_paypal_token_{hash}` transient) |
| Widget | `StripeWidget.tsx`: loads Stripe.js, mounts a card element, creates a PaymentMethod and POSTs `/payment/intent` with `payment_data.payment_method_id`. On `requires_action` it runs `confirmCardPayment()` and POSTs again with `payment_data.payment_intent_id`, which reads the intent back | `PaypalWidget.tsx`: loads the PayPal SDK with the store currency and `intent=capture` or `authorize` (from the capture mode). `createOrder` POSTs `/payment/intent` (creates a PayPal order); `onApprove` POSTs again with `payment_data.order_id` (captures or authorizes it) |
| PaymentIntent / order options | `automatic_payment_methods` with `allow_redirects: never` (no payment method that leaves the page); `receipt_email` is the buyer's email | `custom_id` is the order id |
| Recurring | No (`supports_recurring()` false). vulocart-pro replaces the gateway with one that keeps the card; its hook is the protected `StripeGateway::intent_body()` | No |
| Partial capture / refund | yes / yes | no / yes |
| Webhook check | `Stripe-Signature` (`t=…,v1=…`): HMAC-SHA256 of `{t}.{body}` with the signing secret, compared in constant time; events older than 5 minutes are refused | PayPal's `/v1/notifications/verify-webhook-signature` with the configured webhook id |

Both are offered only when `is_configured()` (enabled, and the keys saved). The widgets are registered in `src/blocks/checkout-engine/payments/index.tsx`, so they ship in the checkout block's `view.js` and in `storefront.js`.

On the first admin page load after this version, VuloCart Pro (`VuloCartPro::adopt_gateway_settings()`) copies the keys of a store that used vulocart-pro's old Stripe and PayPal modules (`vulocart_pro_stripe_*`, `vulocart_pro_paypal_*`) into the new ones, only where the new key is empty, once (option `vulocart_gateway_settings_adopted`).

## Currencies

Amounts are kept in the currency's normal unit (12.50 USD, 1500 JPY, 1.250 KWD). `VuloCart\Currency::decimals()` says how many decimals a currency has (0, 2 or 3; filter `vulocart_currency_decimals`), and every total a buyer is charged is rounded with `Currency::round()`. A gateway converts to its own unit itself, because providers have exceptions:

| Gateway | Conversion |
|---|---|
| Stripe | Currencies without decimals as whole units, except ISK and UGX (in hundredths). Three-decimal currencies in thousandths, rounded to the nearest 10. The rest in hundredths |
| PayPal | A decimal string. HUF, JPY and TWD without decimals (`WHOLE_UNITS`) |

A new gateway should do the same and never assume two decimals.

A gateway that does not take every currency has a method `supports_currency( string $currency ): bool`. It is optional and not part of the interface; the gateway is left out at checkout, and for paying an existing order, when it answers no. `PaypalGateway` has one (filter `vulocart_paypal_currencies`).

## Settings

| Key | Default | Meaning |
|---|---|---|
| `enable_manual_payment` | on | Offer the manual (offline settlement) method |
| `default_payment_status` | `pending` | Status a new manual-payment order starts at |
| `enable_bank_transfer`, `bank_transfer_instructions` | off | Offer bank transfer and show the instructions on the confirmation |
| `enable_cash_on_delivery` | off | Offer cash on delivery |
| `payment_capture_mode` | `immediate` | `immediate` or `manual` |
| `enable_stripe`, `stripe_mode` | off, `live` | Stripe, and which key set it uses: `live` or `sandbox` |
| `stripe_publishable_key`, `stripe_secret_key`, `stripe_webhook_secret` | empty | Stripe's live keys |
| `stripe_test_publishable_key`, `stripe_test_secret_key`, `stripe_test_webhook_secret` | empty | Stripe's test keys, used when `stripe_mode` is `sandbox` |
| `enable_paypal`, `paypal_mode` | off, `live` | PayPal, and which credentials and API host it uses: `live` or `sandbox` |
| `paypal_client_id`, `paypal_client_secret`, `paypal_webhook_id` | empty | PayPal's live credentials |
| `paypal_test_client_id`, `paypal_test_client_secret`, `paypal_test_webhook_id` | empty | PayPal's sandbox credentials, used when `paypal_mode` is `sandbox` |

Read a gateway's keys through `StripeGateway::settings()` / `PaypalGateway::settings()`, which return the chosen mode's set, never the stored keys directly. The old `paypal_sandbox` switch is moved once by `PaypalGateway::adopt_legacy_sandbox()` (on `init`): a store that had it on gets `paypal_mode = sandbox` and its credentials in the `paypal_test_*` keys.

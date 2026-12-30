# Shipping and Tax

## What it does

Under **VuloCart → Settings → Shipping & Tax** you decide what shipping costs and how tax is charged. Both are worked out on the server when the order is placed, so a shopper cannot change them.

## Why it matters

Shipping and tax are part of the final price. Wrong settings mean orders that lose money or break the law. The Review step of the checkout shows the real total before the shopper pays.

Shipping and Taxes are optional modules. A store that does not ship, or does not charge tax, can switch them off under **Settings → Modules**.

## Shipping

### How the price is chosen

1. If the shipping address is in one of your **zones**, the shopper chooses from that zone's rates that fit the cart's weight.
2. Otherwise (no zone matches, or no rate of the zone covers the weight) the shopper gets the **flat rate**.

The cost is worked out again on the server when the order is placed, from the same address, weight and subtotal.

### Flat rate

Go to **Settings → Shipping & Tax → Shipping rates**.

| Setting | What it does |
|---|---|
| **Flat rate shipping cost** | What shipping costs when the address is in no zone, or its zone has no rate for the cart. Leave it at **0** for free shipping. Switch the Shipping module off under Modules to stop offering shipping at all |

A cost of 0 is shown as "Free shipping".

### Local pickup

Under the flat rate on **Shipping rates**. Switch on **Offer local pickup** to let buyers collect their order from you instead.

| Setting | What it does |
|---|---|
| **Name at checkout** | What the buyer sees, e.g. "Collect from our shop". Leave blank for "Local pickup" |
| **Pickup cost** | Leave it at 0 to make pickup free |
| **Where and when to collect** | Shown when the buyer chooses pickup, and in their order confirmation email |

Pickup is offered next to the other shipping methods, wherever the order would go. Tax on a pickup order is worked out for your store address. The buyer still enters an address at checkout.

### Zones

Go to **Settings → Shipping & Tax → Zones** and click **Add zone**. A zone is a set of places that share rates, for example *Domestic* or *Europe*.

| Field | What it does |
|---|---|
| **Name** | For you; shoppers see the rate labels, not the zone name |
| **Countries** | Search and pick the countries, for example *United States* and *Canada* |
| **Regions (optional)** | Pick states or regions of the countries chosen, for example *California, United States*. A country with regions picked matches only those regions; the zone's other countries still match in full. For a country VuloCart has no region list for, type its code as country:region, for example `FR:IDF`. Removing a country also removes its regions |
| **Priority** | When an address is in more than one zone, the higher priority wins. Give a narrow zone (one state) a higher priority than a wide one (the whole country) |

Deleting a zone deletes its rates.

### Zone rates

Under the flat rate on **Shipping rates**, the **Zone rates** list says what each zone costs. Click **Add rate**:

| Field | What it does |
|---|---|
| **Zone** | The zone the rate belongs to |
| **Label** | What the shopper sees, for example *Standard* or *Express* |
| **Base cost** | The price for the band's minimum weight |
| **Min weight (kg)**, **Max weight (kg)** | The cart weights this rate covers, in kg. Leave max empty for no upper limit |
| **Cost per kg** | Added for each kg above the min weight. 0 for a fixed price. Products whose weight you entered in g, lb or oz are converted to kg |
| **Free shipping above** | Order subtotal at which this rate costs nothing. Empty for never |

A zone can have several rates: give them different labels (Standard, Express) to let shoppers choose, or different weight bands (0–5, 5–20, 20 and up) to price by weight.

Cart weight is each product's weight (the **Shipping** card of the product) times the quantity. A variant with its own weight uses that.

**Example.** Zone *Domestic* (US). Rate *Standard*: base cost 5, min weight 0, max weight 10, cost per kg 1, free above 100. A 3 kg cart of $50 pays 5 + (3 − 0) × 1 = $8; the same cart at $120 ships free. A 12 kg cart matches no band of this rate, so add a second rate from 10 up.

### Packages, live carrier rates and labels (Pro)

With VuloCart Pro and the same Shipping card, you also get **Packages** (the boxes you ship in), live carrier rates, tracked shipments, label purchase, returns, and tracking of pickups (scheduled, ready, collected) once a buyer chose local pickup. Live carrier quotes are offered alongside your zone rates. See the Pro guide on [shipping and fulfillment](../../../../../plugins/vulocart-pro/docs/user/SHIPPING-AND-FULFILLMENT.md).

## Tax

Go to **Settings → Shipping & Tax → Tax**.

### Calculation

| Setting | What it does |
|---|---|
| **Calculate tax based on** | Which address decides the tax: *Shipping address* (most places), *Billing address* (EU digital sales follow the buyer's billing country) or *Store address* |
| **Prices already include tax** | On: tax is taken out of the listed price and shown as "includes". Off: tax is added on top at checkout |
| **Charge tax on shipping** | Applies the Standard class's rates that are marked "Applies to shipping". Only once you have entered tax rates |

### Display

Whether buyers see prices with or without tax. What they pay stays the same. These need the **Taxes** module.

| Setting | What it does |
|---|---|
| **Prices in the shop** | *As I enter them* (the default), *Including tax* or *Excluding tax*, for product lists and pages. Nobody has entered an address yet, so tax here is worked out for your store address |
| **Prices in the cart and checkout** | The same choice for lines, subtotal and shipping. Including tax, the total says how much of it is tax. Excluding tax, the tax is its own line |
| **Price suffix** | Text after every price in the shop, e.g. "incl. VAT". Leave empty for none |

### Store address

When tax is based on the store address, or an order has no address yet, VuloCart uses **Settings → General → Store location**. Enter the state or region as the code your tax rates use, for example CA, NY or KA.

### Tax rates

The **Tax rates** panel is where you say what you charge in each place.

1. Press **+ Add rate** and enter: **Country** (or *Any country*), optionally **State** and **Postcode**, the **Rate %**, a **Name** (for example "VAT"), a **Priority**, and whether it **Applies to shipping**.
2. Where rates overlap, the most specific one wins (a postcode beats a state, a state beats a country).
3. Rates with **different priorities add together**. Use this for stacked taxes: a federal tax at priority 1 and a regional tax at priority 2 are both charged. India's CGST + SGST and Canada's GST + PST work this way. Each tax shows on its own line in the checkout summary.
4. **Delete rate** removes a rate.

### Start from a preset

Instead of typing rates, choose one under **Start from a preset** and press **Apply**: *EU VAT (27 countries)*, *United Kingdom VAT*, *India GST* (you pick the slab and your state code), *Australia GST*, *New Zealand GST*, *Singapore GST* and *Canada GST (federal only)*. A preset **replaces your Standard-class rates**. Rates change, so check them with your tax adviser.

### Tax classes

Some products are taxed differently, such as food or books.

1. Under **Tax classes** type a name (for example "Digital goods") and press **Add class**.
2. Pick the class and enter its rates.
3. On the product's edit page, choose that class. Products without a class use **Standard**. Deleting a class moves its products back to Standard.

### Flat rate (before you add rates)

If you have not entered any rates, the **Flat rate (%)** applies to every order. As soon as you add a rate, the flat rate stops being used. Leave it at 0 to charge no tax.

### Tax and Pro

VuloCart Pro can calculate tax automatically with **Stripe Tax**, and can remove the VAT for EU business buyers with a valid VAT number (**reverse charge**). See the Pro guide on [tax](../../../../../plugins/vulocart-pro/docs/user/TAX-AND-COMPLIANCE.md).

## Related

- [CHECKOUT](CHECKOUT.md), [ORDERS](ORDERS.md), [PRODUCTS](PRODUCTS.md)

# Reports

## What it does

**VuloCart → Reports** shows your sales for any dates: what you took, what you gave away in discounts, what you refunded, and what you kept. It compares every figure with the period just before, breaks sales down by day, week or month, and lists your best-selling products, the payment methods used and the coupon codes redeemed. The table downloads as a CSV file for your accountant or a spreadsheet.

The tab is there while the Order module is on.

## Why it matters

The Dashboard tells you how today and the last few weeks are going. Reports answer the questions that come later: how did last month compare with the one before, which products carry the store, did the summer sale pay off, what do I report for tax.

## How to use it

1. Go to **VuloCart → Reports**.
2. Pick the **Dates**: last 7, 30 or 90 days, this month, last month, this year, or **Custom** for any start and end date (up to two years).
3. Pick **Show by**: day, week or month. The report chooses one that suits the dates; you can change it.
4. Read the figures. Each one shows the change against the same number of days just before, in green when it improved and red when it fell.
5. Click **Export CSV** to download the period table.

## The figures

| Figure | What it is |
|---|---|
| **Gross sales** | What the products sold for, before discounts |
| **Discounts** | What coupons (and, with Pro, gift cards) took off |
| **Shipping** | Shipping charged |
| **Tax** | Tax charged |
| **Total sales** | What shoppers paid: gross sales less discounts, plus shipping and tax |
| **Refunds** | What you paid back |
| **Net sales** | Total sales less refunds: what you kept |
| **Orders**, **Items sold**, **Average order** | How many paid orders, how many units, and total sales per order |

## The sections

| Section | What it shows |
|---|---|
| Chart | Net sales per day, week or month. Point at a bar for its figures |
| **Sales summary** | The figures above, from gross to net |
| **Top products** | The ten products with the most sales, with units sold |
| **Payment methods** | Orders and total sales per method. *Not recorded* is orders created without one, such as manual orders |
| **Coupons** | Each code used, with its orders and the discount given |
| **By period** | Every day, week or month, newest first. This is what Export CSV downloads |

## What counts as a sale

- An order counts once it is **paid**. Unpaid, failed, draft and cancelled orders are left out.
- It counts on the **day it was placed**, in your site's timezone (Settings → General in WordPress).
- A refund counts against the order it belongs to, so refunding a March order lowers March.
- A refundable deposit (Rentals, in VuloCart Pro) is not a sale. Only what you keep of it counts.
- Amounts are in your store currency. An order in another currency is converted at the rate of the day it was placed (with **Multi-currency** in VuloCart Pro). Orders in another currency without a known rate are added up as they are.
- A week starts on the day set under **Settings → General → Week Starts On** in WordPress.

## Related

- [DASHBOARD](DASHBOARD.md): today's takings and your to-do list.
- [ORDERS](ORDERS.md): refunds and payment status.
- [COUPONS](COUPONS.md): the codes in the Coupons section.

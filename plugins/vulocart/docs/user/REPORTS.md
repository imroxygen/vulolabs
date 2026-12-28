# Reports

## What it does

**VuloCart → Reports** tells you how your sales changed, why, and what to do about it. Pick any dates and it compares them with the same number of days just before: whether net sales went up or down, whether that came from orders, from what customers spend per order or from refunds, and which products need your attention. The figures download as a CSV file for your accountant or a spreadsheet.

The tab is there while the Order module is on.

## Why it matters

The Dashboard tells you how today and the last few weeks are going. Reports answer the questions that come later: why was this month better than the last, which products carry the store, what is about to sell out, did the summer sale pay off, what do I report for tax.

## How to use it

1. Go to **VuloCart → Reports**.
2. Click the dates at the top right and pick the last 7, 30 or 90 days, this month, last month or this year. For any other dates (up to two years), fill in **From** and **To** and click **Show these dates**.
3. Read the line at the top. It says how net sales changed, the main reason, and the dates it compares with.
4. Go through **Worth acting on**. Each line links to the place where you can do something about it.
5. Use **Show by** above the chart to see days, weeks or months. The report chooses one that suits the dates.
6. Click **Export CSV** to download every day, week or month as a table.

If nothing sold in the dates you picked, the report says when your last sale was and offers to show the 30 days up to then.

## The four figures

Each figure shows what it was in the period before and what the change did to your net sales, in green when it added money and red when it cost you.

| Figure | What it is |
|---|---|
| **Net sales** | What shoppers paid, less refunds. Shipping and tax are included |
| **Orders** | How many paid orders |
| **Average order** | What shoppers paid per order, before refunds |
| **Refunds** | What you paid back |

## Worth acting on

At most four lines, the most pressing first:

| Line | When it shows |
|---|---|
| A product is **sold out** or **runs out in about … days** | At the pace of these dates its stock lasts two weeks or less. Only for dates that end today, and products that sold at least 3 |
| A product **sold … less** | Its sales fell by 30% or more. The product that lost the most is shown |
| **Refunds took …% of sales** | 5% or more, and more than before |
| **Discounts took …% of product sales** | 15% or more, and more than before |
| A product **sold … more** | Its sales grew by half or more, with at least 5 sold |

Apart from stock, these need at least 5 orders in both periods. With fewer, one order more or less would already look like a trend.

## The sections

| Section | What it shows |
|---|---|
| Chart | Net sales per day, week or month, in front of the period before in grey. Point at a bar for its figures |
| **Products** | What sold most: units, sales, change against the period before, and what is in stock now. Stock shows only for dates that end today. **Show all** lists up to 50 products |
| **Returning customers** | How many of the customers had bought before these dates, and how much of the product sales they brought |
| **How net sales add up** | Product sales, less discounts, plus shipping and tax, less refunds |
| **Coupons** | Each code used, with its orders, the product sales in those orders, and the discount given |
| **Payment methods** | Orders and sales per method. *Not recorded* is orders created without one, such as manual orders |
| **All figures by day** (week, month) | Click to open: every period with all its figures, newest first. This is what Export CSV downloads |

A section without anything to show is left out. On a phone, some tables leave out the number of orders or units.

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
